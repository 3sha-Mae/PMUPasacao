export type MonthlyRevenue = {
  period: string;
  revenue: number | null;
  transactions: number;
  expenses: number | null;
};

type ForecastDay = {
  forecast_date: string;
  predicted_revenue: number | string | null;
  id?: number;
  model_version?: string | null;
};

export const workbookSarimaModel = "sarima-workbook-v1";
export const retrospectiveSarimaModel = "sarima-retrospective-v1";

export function summarizeMonthlyForecasts(year: number, forecasts: ForecastDay[]) {
  const byDate = new Map<string, ForecastDay>();
  for (const forecast of forecasts) {
    const date = forecast.forecast_date.slice(0, 10);
    const parsed = new Date(date + "T00:00:00Z");
    if (!Number.isFinite(parsed.getTime()) || parsed.toISOString().slice(0, 10) !== date
      || parsed.getUTCFullYear() !== year || forecast.predicted_revenue == null
      || !Number.isFinite(Number(forecast.predicted_revenue))) continue;
    const existing = byDate.get(date);
    if (!existing || (forecast.id ?? 0) >= (existing.id ?? 0)) byDate.set(date, forecast);
  }
  return Array.from({ length: 12 }, (_, index) => {
    const month = index + 1;
    const suffix = String(month).padStart(2, "0");
    const days = [...byDate].filter(([date]) => date.startsWith(year + "-" + suffix + "-"));
    const prediction = days.length ? days.reduce((sum, [, row]) => sum + Number(row.predicted_revenue), 0) : null;
    return {
      month: index,
      totalRevenue: prediction,
      count: days.length,
      workbookDays: days.filter(([, row]) => row.model_version === workbookSarimaModel).length,
      retrospectiveDays: days.filter(([, row]) => row.model_version === retrospectiveSarimaModel).length,
      daysInMonth: new Date(Date.UTC(year, month, 0)).getUTCDate(),
    };
  });
}

export function recommendMonthlyRevenue(
  projection: number | null,
  forecastDays: number,
  daysInMonth: number,
  prior: MonthlyRevenue | null,
): string {
  if (projection === null) return "No forecast available.";
  if (forecastDays < daysInMonth) return "Complete the daily forecast before comparing full-month totals.";
  if (prior?.expenses == null || prior.revenue === null) {
    return "Verify prior-year revenue and expenses before making spending decisions.";
  }
  if (projection < prior.expenses) {
    return "Review discretionary spending and confirm essential costs before committing funds.";
  }
  if (projection < prior.revenue) {
    return "Plan for lower collections and monitor weekly revenue against the forecast.";
  }
  return "Maintain planned operations and review actual collections and expenses weekly.";
}
