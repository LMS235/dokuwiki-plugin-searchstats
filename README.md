# dokuwiki-plugin-searchstats

DokuWiki plugin that stores search keywords and displays stats in the admin backend.

Originally written by Michael Schuh (https://github.com/Imhodad/dokuwiki-plugin-searchstats),
maintained in this fork since 2026-12.

All documentation for this plugin can be found at
https://www.dokuwiki.org/plugin:searchstats

Requires DokuWiki 2020-07-29 "Hogfather" or newer.

## Changes in 2026-12-08

- PHP 8 compatibility: no more warnings or errors when searching (#15)
  or before the first search on a new install (#12, #13, #16)
- Replaced the Google Image Charts graph (service shut down) with a
  plain HTML bar chart; search words are no longer sent to Google (#17)
- Escape all output in the admin page
- Lock the index files, so concurrent searches no longer lose counts
- Use the current DokuWiki search API when available (no deprecation log entries)
- Existing statistics in data/index/searchstats are kept and read as before
