# SongPress

A song catalog manager for WordPress. Every song and every version under one serial number, a phone catalog, sharing links, and a profile for each writer.

- Originals are `0012`. Versions add two digits: `0012-01`, `0012-02`. Release information lives on versions.
- Each version has its own writers, performers, producers and splits.
- Three SongPress classes, separate from WordPress roles: Manager, Writer, Viewer. WordPress administrators are always Managers.
- Cover art and audio come from the WordPress Media Library, and files can be dragged onto the song editor.
- Share a song with a link that previews with its cover art and title in Messages.
- ChordPro charts render with chords above the words.
- Archive instead of delete, a history of changes, CSV export.
- Import from the old S&P Catalog SQLite file, with a dry-run report first.
- Updates itself from the main branch on GitHub (can be turned off in SongPress > Settings).

## Install

Download the repository zip (Code > Download ZIP), then in WordPress go to Plugins > Add New Plugin > Upload Plugin. SongPress creates a Catalog page and a My songs page when you activate it.

## Releasing a new version

Merging to `main` is shipping. Sites running SongPress read the `Version:` line of `songpress.php` on `main` every hour (and whenever Plugins or Updates is opened) and offer the update under Dashboard > Updates. No tag or GitHub release is needed.

1. Change the version in `songpress.php` (the `Version:` header and `SONGPRESS_VERSION`) and `readme.txt` (`Stable tag`), and add a `= X.Y.Z =` entry at the top of the changes in `readme.txt`.
2. Open a pull request. The Tests workflow checks the three version numbers match and runs every test.
3. Merge it once the tests pass.

## Tests

```
php tests/run.php        # pure classes
php tests/versions.php   # versions, history, sharing, export, media (SQLite stand-in for the database)
node tests/session-merge.js && node tests/session-recorder.js && node tests/transcriber.js
```

## License

GPL-2.0-or-later. SongPress is not made or endorsed by WordPress, and is unrelated to the "Songpress" chord-typesetting program by Luca Allulli (Skeed).
