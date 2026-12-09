import argparse
import calendar
import json
import re
from datetime import date, datetime, timedelta
from decimal import Decimal
from pathlib import Path

from openpyxl import load_workbook


FEES = (
    "Usage", "Fish Unloading", "Auxiliary Invoice", "Parking",
    "Cash Tickets (PPA)", "Cash Tickets (PMU)", "Wharfage", "Storage",
    "Rental", "Accreditation", "Entrance", "Others",
)
DATE_FIXES = {(2, "21/18/2026"): date(2026, 2, 18), (6, "01/02/2026"): date(2026, 6, 2)}


def normalize_day(value, month, year):
    fixed = DATE_FIXES.get((month, value))
    if fixed is not None:
        return fixed

    if isinstance(value, datetime):
        parsed = value.date()
    else:
        parsed = datetime.strptime(value.strip(), "%m/%d/%Y").date()
    if parsed.month != month and isinstance(value, datetime) and parsed.day == month:
        parsed = date(parsed.year, month, parsed.month)
    if parsed.month != month or parsed.year != year:
        raise ValueError(f"Unexpected date {value!r} in {year}-{month:02d}")
    return parsed


def money(value):
    if value is None or isinstance(value, str) and not value.strip():
        return Decimal("0")
    if type(value) not in (int, float):
        raise ValueError(f"Expected a numeric collection amount, got {value!r}")
    result = Decimal(str(value))
    if result != result.quantize(Decimal(".01")) or result < 0:
        raise ValueError(f"Invalid collection amount: {value!r}")
    return result


def parse_workbook(path):
    book = load_workbook(path, read_only=True, data_only=True)
    try:
        flattened = []
        period = None
        month_rows = []
        for row_number, row in enumerate(book["Sheet1"].iter_rows(max_col=14, values_only=True), 1):
            label = row[0].strip() if isinstance(row[0], str) else ""
            if label.startswith("FOR THE MONTH OF "):
                if month_rows:
                    raise ValueError("Missing monthly total before a new month")
                period = datetime.strptime(label.removeprefix("FOR THE MONTH OF "), "%B %Y")
            if label == "TOTAL" and period:
                days = calendar.monthrange(period.year, period.month)[1]
                expected = [date(period.year, period.month, 1) + timedelta(days=n) for n in range(days)]
                if [date.fromisoformat(r["date"]) for r in month_rows] != expected:
                    raise ValueError(f"Missing, duplicate or out-of-order dates for {period:%Y-%m}")
                if sum(Decimal(r["total"]) for r in month_rows) != money(row[13]):
                    raise ValueError(f"Daily amounts do not reconcile to {period:%Y-%m} total")
                flattened.extend(month_rows)
                month_rows = []
                period = None
                continue
            if period and (isinstance(row[0], datetime) or re.fullmatch(r"\d{1,2}/\d{1,2}/\d{4}", label)):
                day = normalize_day(row[0], period.month, period.year)
                raw_fees = list(row[1:13])
                if raw_fees[4] == "NO COLLECTION OF PPA DUE TO WEATHER CONDITION (HABAGAT)":
                    raw_fees[4] = 0
                fees = {name: money(value) for name, value in zip(FEES, raw_fees)}
                total = money(row[13])
                if sum(fees.values()) != total:
                    raise ValueError(f"Fee totals disagree at worksheet row {row_number}")
                month_rows.append({
                    "date": day.isoformat(), "worksheet_row": row_number, "total": format(total, ".2f"),
                    "fees": {name: format(value, ".2f") for name, value in fees.items() if value},
                })
        if month_rows or not flattened or len({row["date"] for row in flattened}) != len(flattened):
            raise ValueError("The workbook has an incomplete month or duplicate dates")
        return {"source": path.name, "days": flattened}
    finally:
        book.close()


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Validate the PMU monthly collection monitoring workbook")
    parser.add_argument("workbook", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    results = parse_workbook(args.workbook)
    args.output.write_text(json.dumps(results, indent=2), encoding="utf-8")
    print(f'{len(results["days"])} days, PHP {sum(Decimal(r["total"]) for r in results["days"]):,.2f}')
