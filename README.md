# PMU Pasacao - Fish Port Operations Management System

A web-based fish port operations management system with revenue forecasting for the Port Management Unit (PMU) of Pasacao, Camarines Sur.

## Project Structure

- PMUAPI/ - Laravel 13 backend (PHP)
- PMUUI/ - Nuxt 3 frontend (Vue 3)
- PMUML/ - Flask ML service (Python)

## Features

### 1. Transaction Management
- Records fish unloading, fee assessment, and collection
- Stakeholder management (buyers, brokers, renters)
- Fee type catalog (unloading, weighing, storage, etc.)
- Per-fee-type Excel reports

### 2. Inventory Management
- Tracks port resources (equipment, materials, supplies)
- Stock change logs with audit trail
- Low-stock alerts on dashboard

### 3. Revenue Forecasting
- ARIMA, SARIMA, and Linear Regression models
- Data-driven peak/off-peak classification
- Weather integration (temperature, rainfall, wind)
- Scheduled daily feature building and forecast generation
- One-click forecast generation from dashboard

## Quick Start

### Backend
cd PMUAPI
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan ml:build-features

Password reset emails require a delivery mailer. For Hostinger SMTP, configure
MAIL_MAILER=smtp, MAIL_SCHEME=smtps, MAIL_PORT=465, and the authenticated
mailbox credentials in the server .env. Set MAIL_FROM_ADDRESS to an authorized
sender and FRONTEND_URL to the public PMU site so reset links open there.
Refresh Laravel's configuration cache after changing these settings.

### Frontend
cd PMUUI
npm install
npm run build

### ML Service
cd PMUML
pip install -r requirements.txt
python src/web.py

## Key Commands

- php artisan ml:build-features - Build transaction_revenue and features tables
- php artisan forecast:seed --days=30 --model=sarima - Generate forecast
- php artisan schedule:run - Run scheduled tasks

## Routes

### Revenue and operating expenses

- GET /api/v1/revenue/summary requires `view reports` and accepts optional `year` and `month` filters. It totals completed transactions and reports profit only when the selected months have confirmed expense totals.
- PUT /api/v1/revenue/expenses accepts `year`, `month`, and the confirmed monthly operating expense `amount` in PHP. It requires the `edit settings` permission. Submitting the same month replaces its total. Submit zero only when the month was confirmed to have no expenses.
- Inventory Planning shows actual revenue beside projected revenue and displays variance when the forecast covers the same elapsed dates. Stock recommendations use inventory levels and recorded stock usage. Expense entry currently uses the API.

### Forecasting
- GET /api/v1/forecasts - List all forecasts
- GET /api/v1/forecasts/model/arima - List ARIMA forecasts
- GET /api/v1/forecasts/model/sarima - List SARIMA forecasts
- GET /api/v1/forecasts/model/linear-regression - List LR forecasts
- POST /api/v1/forecasts/train/arima - Train ARIMA model
- POST /api/v1/forecasts/train/sarima - Train SARIMA model
- POST /api/v1/forecasts/train/linear-regression - Train LR model

For a completed year or month with missing SARIMA dates, run
`php artisan forecast:backfill-sarima 2026 --python=/path/to/python` from PMUAPI
with the sibling PMUML checkout and its Python dependencies. Add `--apply` to
save the results. Each month uses up to 365 prior daily revenue records and
requires at least 90 observations with some nonzero revenue. The command
keeps existing records and labels the new rows as retrospective estimates.

### Reports
- GET /api/v1/reports/transaction?type=daily&date=... - Transaction report JSON
- GET /api/v1/reports/transaction/xlsx?type=daily&date=... - Transaction report Excel

## Database Tables

### Core Tables
- users - System users (port manager, statistician)
- stakeholders - Buyers, brokers, renters
- stakeholder_types - Stakeholder categories
- fee_types - Fee catalog (unloading, weighing, etc.)
- transactions - One row per transaction
- transaction_items - One row per fee charged per transaction
- inventory_items - Port resources
- inventory_logs - Stock change history
- revenue_histories - Daily revenue totals
- weather_data - Daily weather records

### Forecasting Tables
- transaction_revenue - Combined revenue + weather + date features (append-only)
- transaction_revenue_features - Lag and rolling features (regenerated)
- revenue_forecasts - General forecasts
- revenue_forecasts_arima - ARIMA-specific forecasts
- revenue_forecasts_sarima - SARIMA-specific forecasts
- revenue_forecasts_linear_regression - Linear Regression forecasts

## Roles and Permissions

- Port Manager: View dashboard, forecasts, inventory; trigger forecasts
- Statistician: Create/edit transactions, stakeholders, inventory, fee types
- Permissions enforced via spatie/laravel-permission

## Scope and Limitations

- Web-only, office-based operations
- Physical transactions recorded manually by statistician
- No real-time physical tracking
- No automated procurement or supplier management
- No mobile app or hardware integration
- No external government system integration
- Forecasts are estimates for planning, not guaranteed predictions
