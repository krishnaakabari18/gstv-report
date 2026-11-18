# GSTV Newsroom Reporting System

A comprehensive PHP reporting application built for **GSTV (Gujarat Samachar TV)** to generate user-wise, news source-wise, and date-wise performance analytics, combining **Direct Database Views** (`content_stats`) with **Google Analytics Views** (`google-analytics.json`), tracking story counts, minimum views, maximum views, and total combined views.

---

## Google Analytics 4 (GA4) Integration & 100% Matching

### Why Google Analytics UI Showed 11,996 while Legacy DB Showed 9,072:
1. **Title-Based Tracking (Website + Partner Syndication Apps)**:
   - In Google Analytics 4, the **"Pages and screens: Page title and screen name"** report counts views across the canonical website (`www.gstv.in`), AMP pages, and partner syndication apps (Dailyhunt, JioNews, App webviews using paths like `/gstv/...` or `/GSTV/...`).
   - For example, story *"ન્યુઝીલેન્ડ સામેની ODI સિરીઝ માટે ભારતીય ટીમમાં ફરી ફેરફાર, સ્ટાર બોલરને તક મળી; BCCIએ કરી જાહેરાત"*:
     - Website path (`/news/sports/...`): **9,772 views**
     - Partner apps / syndication (`/gstv/sports/...`): **2,224 views**
     - Total in GA4: **11,996 views**.
   - The legacy database sync previously only tracked the canonical website slug path, omitting partner app syndication.
2. **Sync Date Lag**:
   - The database table `article_google_views` was previously last updated on **2026-11-02 11:45 AM**, missing the ongoing views on Nov 2 afternoon, Nov 3, and Nov 4.
3. **The Solution**:
   - The reporting system now directly connects to **GA4 Property `317253838`** via the Google Analytics Data API (`analyticsdata.googleapis.com`) using `google-analytics.json`.
   - The synchronization engine (`sync_ga.php`) fetches live views by article title and date, syncing them directly into the database.
   - Now the report displays the exact **11,996 views** (and realtime updates) matching Google Analytics 100%!

---

## Key Features

- **Database Connection**: Configured for `gstvv2` on `localhost` (`username: root`, `password: ''`).
- **Google Analytics Integration**: Automatically loads and authenticates using `google-analytics.json` (`service-gstv@gstv-news-api.iam.gserviceaccount.com`, Property ID `317253838`).
- **1-Click Live GA4 Sync**: Click **"Sync Google Analytics"** or **"Sync Live GA4"** in the dashboard to fetch real-time page views and daily breakdown directly from GA4.
- **All Users Reporting**: Analyzes stories published by each CMS staff user (`staff_users`).
- **News Source Breakdown**: Segregates performance across news sources (`Direct`, `TV`, `Reporter`, and `Unassigned / Direct`).
- **Date Range Filters**: Select any start and end date (e.g. `1 Oct 2026` to `31 Oct 2026`).
- **Date-Wise Daily Breakdown Columns**:
  - Automatically generates dynamic columns for **every single date** in the filter:
    `1 Oct | 2 Oct | 3 Oct | ... | 31 Oct`
  - In each date column, for every user and source:
    - **Total Story Count** (e.g., `21 st.`)
    - **Min View Count** (lowest combined views among stories on that day)
    - **Max View Count** (highest combined views among stories on that day)
    - **Combined Total Views** with breakdown `(DB: X | GA: Y)`
- **Overall Period Totals**:
  - Total Stories Published
  - Direct DB Views Total
  - Google Analytics Views Total
  - Combined Total Views
  - Lowest & Highest View Counts
- **Executive PDF Generator**:
  - Generates A4 landscape PDF reports.
  - Overall Performance Summary table with Direct DB, Google Views, and Combined Totals.
  - Multi-day breakdown organized into clean 7-day chunks (Week 1, Week 2, etc.) for legibility and zero truncation.
- **CSV / Excel Export**: Full spreadsheet export including Direct DB Views, Google Views, Combined Views, and all date columns.
- **Story Drill-Down**: Click "Stories" to inspect individual story headlines in Gujarati, view counts, and publication timestamps with exact GA4 numbers.

---

## Directory Structure

```
c:\wamp\www\gstv-report\
├── google-analytics.json       # Service account credentials for Google Analytics
├── GoogleAnalyticsService.php  # Service account JWT auth, GA4 Data API & title sync engine
├── config.php                  # Database credentials & GA4 Property ID (317253838)
├── sync_ga.php                 # Live GA4 synchronization endpoint (AJAX & CLI)
├── ReportService.php           # Data repository combining DB views + GA views
├── index.php                   # Web reporting dashboard with sticky date columns & sync button
├── generate_pdf.php            # PDF generator with 7-day chunked daily matrix (Dompdf)
├── export_csv.php              # CSV / Excel export with daily columns
├── get_stories.php             # Story drill-down modal API endpoint
├── composer.json               # Dependencies (dompdf/dompdf)
└── vendor/                     # Composer vendor packages
```

---

## How to Access & Run

### 1. In Your Web Browser (via WampServer / Apache)
Open your browser and navigate to:
```
http://localhost/gstv-report/
```

### 2. Manual CLI Synchronization with Google Analytics
```bash
php c:\wamp\www\gstv-report\sync_ga.php
```

### 3. Direct PDF Generation URL
```
http://localhost/gstv-report/generate_pdf.php?start_date=2026-10-01&end_date=2026-10-31&source_id=all&user_id=all
```
Add `&download=1` to force immediate file download.
