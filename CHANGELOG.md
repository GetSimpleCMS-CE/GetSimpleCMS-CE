# Changelog

## 3.3.30 — 2026-12-22

- Changed the system version number to `3.3.30`.
- Updated the version header in all 16 language files to GetSimple 3.3.30 CE.
- Added SQLite3 storage engine (`GSSTORAGE = 'sqlite'`) with all CMS data, settings, plugin XML data and XML backups stored in `data/gsdata.sqlite`.
- Added SQLite storage selection during installation; default entries are written directly to the selected engine.
- Added XML to SQLite migration and export back to XML in the Health Check storage panel, including a pre-migration ZIP archive.
- Preserved backward compatibility with unmodified XML plugins using a temporary per-request workspace synchronized back to SQLite; plugins with their own database files remain file-based.
- Added pagination to Page Management with a configurable "Pages per page in admin" setting (default 20, 0 disables pagination) and server-side page filtering.
