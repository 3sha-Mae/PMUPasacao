import argparse
import calendar
import json
import math
import sys
from pathlib import Path

import pandas as pd

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from src.forecaster import Forecaster
from src.logger import logger


def estimate_missing_days(year, requested_months, history):
    history["report_date"] = pd.to_datetime(history["report_date"])
    history["revenue_target"] = pd.to_numeric(history["revenue_target"], errors="raise")
    history = history.sort_values("report_date")
    model = Forecaster().get_model("sarima")
    model.fit_options["maxiter"] = 150
    estimates = []
    unavailable = []

    for month_key, dates in requested_months.items():
        month = int(month_key)
        start = pd.Timestamp(year=year, month=month, day=1)
        end = pd.Timestamp(year=year, month=month, day=calendar.monthrange(year, month)[1])
        training = history.loc[
            (history["report_date"] < start)
            & (history["report_date"] >= start - pd.Timedelta(days=365))
        ]
        if len(training) < 90 or not training["revenue_target"].gt(0).any():
            unavailable.append(month)
            continue

        # Fit to the entire dated training window. The selected month is held out.
        model.fit(training, test_size=0.0)
        if model.result.model.seasonal_order != model.seasonal_order:
            raise RuntimeError(f"{start:%Y-%m}: the seasonal model fell back to ARIMA")
        if not model.result.mle_retvals.get("converged", False):
            raise RuntimeError(f"{start:%Y-%m}: the seasonal model did not converge")
        predictions = model.predict(steps=(end - model.last_date).days)
        wanted = set(dates)
        for prediction in predictions:
            if prediction["date"] in wanted:
                amount = prediction["predicted_revenue"]
                if not math.isfinite(amount) or amount < 0:
                    raise ValueError(f'Invalid prediction for {prediction["date"]}')
                estimates.append(prediction)
        if not wanted.issubset(prediction["date"] for prediction in predictions):
            raise RuntimeError(f"{start:%Y-%m}: the model did not return all requested dates")

    return {"estimates": estimates, "insufficient_months": unavailable}


if __name__ == "__main__":
    for handler in logger.handlers:
        handler.setStream(sys.stderr)
    parser = argparse.ArgumentParser()
    parser.add_argument("--input", type=Path)
    parser.add_argument("--output", type=Path)
    args = parser.parse_args()

    request = json.loads(args.input.read_text(encoding="utf-8-sig")) if args.input else json.load(sys.stdin)
    history = pd.DataFrame(request["history"], columns=["report_date", "revenue_target"])
    result = json.dumps(estimate_missing_days(request["year"], request["missing"], history))
    if args.output:
        args.output.write_text(result, encoding="utf-8")
    else:
        print(result)
