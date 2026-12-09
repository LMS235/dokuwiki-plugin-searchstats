# dokuwiki-plugin-searchstats

DokuWiki plugin that stores search keywords and displays stats in the admin backend.

Originally written by Michael Schuh. The original repository
(https://github.com/Imhodad/dokuwiki-plugin-searchstats) is archived,
the plugin is maintained in this repository since 2026-12.
Please report issues here: https://github.com/LMS235/dokuwiki-plugin-searchstats/issues

All documentation for this plugin can be found at
https://www.dokuwiki.org/plugin:searchstats

Requires DokuWiki 2022-07-31 "Igor" or newer.

> **Announcement:** releases from 2027 on will require DokuWiki 2026-07-14 "Mort" or newer.
> Please update DokuWiki in time; the current release keeps working on older versions.

## Configuration

| Option                   | Default | Meaning |
|--------------------------|---------|---------|
| `searchstats_savefolder` | empty   | folder for the statistics, absolute or relative to the DokuWiki directory; empty: `<savedir>/index/searchstats` (or `data/index/searchstats` if statistics of older versions exist there) |
| `searchstats_mincount`   | `1`     | list only words searched at least this often (the top 10 chart always shows the most searched words) |

- The statistics page is shown to admins and managers, only admins can reset the statistics.
- Excluded words (`-word`) and namespaces (`@ns`) are not recorded, every word is counted once per search.
- Words longer than 100 bytes are ignored, at most 20 words are recorded per search.

## Compatibility

An update must not change installations that work: existing statistics are read and kept in the
same format and folder, configuration and helper methods are unchanged. Changed on purpose,
because it was broken before: excluded words (`-word`) are not counted as searched, a word is
counted once per search, overlong words and more than 20 words per search are ignored.

## Changes in 2026-12-10

- Minimum DokuWiki version 2022-07-31 "Igor"; announcement: "Mort" from 2027 on
- Fixed: every search was delayed by about 3 seconds (the statistics file was locked twice)
- All files of the statistics are updated under one lock, each file is written once per search
- Excluded words (`-word`) are no longer recorded, repeated words count once per search
- Overlong words and very long queries no longer blow up the statistics
- The default save folder follows the configured `savedir` (unchanged for existing installations)
- Chart styling moved to `style.css` and uses the template colors
- Automated tests and GitHub Actions workflow (DokuWiki toolchain)

## Changes in 2026-12-09

- Admin menu icon
- New option `searchstats_mincount`: list only words searched at least this often
- Show since when search words are recorded and the time of the last search ([#6](https://github.com/Imhodad/dokuwiki-plugin-searchstats/issues/6))
- Admins can reset the statistics in the admin page ([#7](https://github.com/Imhodad/dokuwiki-plugin-searchstats/issues/7))
- Searches are no longer counted twice when the docsearch plugin is installed
- Code style according to the DokuWiki coding standard (PSR-12)

## Changes in 2026-12-08

- PHP 8 compatibility: no more warnings or errors when searching ([#15](https://github.com/Imhodad/dokuwiki-plugin-searchstats/issues/15))
  or before the first search on a new install ([#12](https://github.com/Imhodad/dokuwiki-plugin-searchstats/issues/12), [#13](https://github.com/Imhodad/dokuwiki-plugin-searchstats/issues/13), [#16](https://github.com/Imhodad/dokuwiki-plugin-searchstats/issues/16))
- Replaced the Google Image Charts graph (service shut down) with a
  plain HTML bar chart; search words are no longer sent to Google ([#17](https://github.com/Imhodad/dokuwiki-plugin-searchstats/issues/17))
- Escape all output in the admin page
- Lock the index files, so concurrent searches no longer lose counts
- Use the current DokuWiki search API when available (no deprecation log entries)
- Existing statistics in data/index/searchstats are kept and read as before

## License

GPL 2, see the LICENSE file.
