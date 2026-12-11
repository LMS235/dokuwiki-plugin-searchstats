<?php

/**
 * SearchStats Plugin: records the search words and displays stats in the admin section
 *
 * Words are stored in one file per word length ("<length>.idx"), one
 * "word;count" entry per line, in the save folder. The time range of the
 * statistics is kept in "meta.json" in the same folder.
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Michael Schuh <mike.schuh@gmx.at>
 */

use dokuwiki\Extension\Plugin;

class helper_plugin_searchstats extends Plugin
{
    /** @var int words longer than this (in bytes) are not recorded */
    public const MAX_WORD_LENGTH = 100;

    /** @var int at most this many different words are recorded per search */
    public const MAX_WORDS_PER_SEARCH = 20;

    /** @var string save folder of older plugin versions, relative to DOKU_INC */
    public const LEGACY_FOLDER = 'data/index/searchstats';

    /** @inheritdoc */
    public function getMethods()
    {
        return [
            [
                'name' => 'getSearchWordArray',
                'desc' => 'returns search words and their counts, most searched first',
                'params' => ['number of words' => 'integer'],
                'return' => ['words' => 'array'],
            ],
            [
                'name' => 'addSearchWord',
                'desc' => 'counts one search word',
                'params' => ['word' => 'string'],
                'return' => ['success' => 'bool'],
            ],
            [
                'name' => 'recordSearch',
                'desc' => 'counts the words of one search and updates the time range',
                'params' => ['words' => 'string[]'],
                'return' => ['success' => 'bool'],
            ],
            [
                'name' => 'getPeriod',
                'desc' => 'returns start of recording (null if unknown) and time of the last search',
                'params' => [],
                'return' => ['period' => 'array'],
            ],
            [
                'name' => 'reset',
                'desc' => 'deletes all recorded search words',
                'params' => [],
                'return' => ['success' => 'bool'],
            ],
            [
                'name' => 'getSaveFolder',
                'desc' => 'returns the absolute folder where data is saved',
                'params' => [],
                'return' => ['savefolder' => 'string'],
            ],
        ];
    }

    /**
     * Get all recorded words with their counts, most searched first
     *
     * @param int|false $amount limit the result to this many words
     * @return array word => count
     */
    public function getSearchWordArray($amount = false)
    {
        $words = [];
        $dir = $this->getSaveFolder();
        if (!is_dir($dir)) return $words; // nothing searched yet

        foreach (glob($dir . '/*.idx') ?: [] as $file) {
            foreach ($this->readIndexFile($file) as $word => $count) {
                $words[$word] = ($words[$word] ?? 0) + $count;
            }
        }

        arsort($words);
        if ($amount && is_numeric($amount)) {
            return array_slice($words, 0, (int)$amount, true);
        }
        return $words;
    }

    /**
     * Count one search word
     *
     * @param string $word
     * @return bool
     */
    public function addSearchWord($word)
    {
        $words = $this->cleanWords([$word]);
        if (!$words) return false;

        $dir = $this->getSaveFolder();
        if (!io_mkdir_p($dir)) return false;

        io_lock($this->getLockName());
        $ok = $this->countWords($words);
        io_unlock($this->getLockName());
        return $ok;
    }

    /**
     * Record the words of one search and update the time range
     *
     * Duplicates are counted once, overlong words are ignored and at most
     * MAX_WORDS_PER_SEARCH words are recorded, so a single request cannot
     * blow up the statistics.
     *
     * @param string[] $words
     * @return bool
     */
    public function recordSearch($words)
    {
        $words = $this->cleanWords($words);
        if (!$words) return false;

        $dir = $this->getSaveFolder();
        if (!io_mkdir_p($dir)) return false;

        // one lock for all files of the statistics: concurrent searches must not lose counts
        io_lock($this->getLockName());
        $meta = $this->readMeta();
        if (!array_key_exists('since', $meta)) {
            // existing statistics from older plugin versions: start is unknown
            $meta['since'] = $this->hasData() ? null : time();
        }

        $ok = $this->countWords($words);

        $meta['last'] = time();
        $ok = $this->writeFile($dir . '/meta.json', json_encode($meta)) && $ok;
        io_unlock($this->getLockName());
        return $ok;
    }

    /**
     * Get the time range of the statistics
     *
     * @return array ['since' => int|null, 'last' => int|null]; since is null when unknown
     */
    public function getPeriod()
    {
        $meta = $this->readMeta();
        return [
            'since' => isset($meta['since']) ? (int)$meta['since'] : null,
            'last' => isset($meta['last']) ? (int)$meta['last'] : null,
        ];
    }

    /**
     * Delete all recorded search words and start a new recording period
     *
     * @return bool
     */
    public function reset()
    {
        $dir = $this->getSaveFolder();
        if (!is_dir($dir)) return true;

        io_lock($this->getLockName());
        $ok = true;
        foreach (glob($dir . '/*.idx') ?: [] as $file) {
            $ok = @unlink($file) && $ok;
        }
        $ok = $this->writeFile($dir . '/meta.json', json_encode(['since' => time(), 'last' => null])) && $ok;
        io_unlock($this->getLockName());
        return $ok;
    }

    /**
     * Get the absolute save folder
     *
     * Without configuration the statistics are kept in the index directory of
     * the wiki (<savedir>/index/searchstats), or in the location of older
     * plugin versions if statistics exist there. A configured relative path is
     * resolved against the DokuWiki directory.
     *
     * @return string
     */
    public function getSaveFolder()
    {
        global $conf;

        $dir = rtrim(trim((string)$this->getConf('searchstats_savefolder')), '/\\');
        if ($dir === '') {
            if (is_dir(DOKU_INC . self::LEGACY_FOLDER)) return DOKU_INC . self::LEGACY_FOLDER;
            return $conf['indexdir'] . '/searchstats';
        }
        if (!preg_match('/^(?:[a-zA-Z]:)?[\/\\\\]/', $dir)) return DOKU_INC . $dir;
        return $dir;
    }

    /**
     * @deprecated use getSaveFolder()
     * @return string
     */
    public function _getSaveFolder() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        return $this->getSaveFolder();
    }

    /**
     * Normalize the words of a search
     *
     * @param mixed $words list of words
     * @return string[] unique, non-empty words without line breaks and separators
     */
    protected function cleanWords($words)
    {
        $clean = [];
        foreach ((array)$words as $word) {
            if (!is_scalar($word)) continue;
            $word = trim(str_replace([';', "\n", "\r"], '', (string)$word));
            if ($word === '' || strlen($word) > self::MAX_WORD_LENGTH) continue;
            $clean[$word] = true;
            if (count($clean) >= self::MAX_WORDS_PER_SEARCH) break;
        }
        // numeric words become integer array keys - cast them back
        return array_map('strval', array_keys($clean));
    }

    /**
     * Increase the counts of the given words, each index file is rewritten once
     *
     * Must be called while holding the lock.
     *
     * @param string[] $words cleaned words
     * @return bool
     */
    protected function countWords($words)
    {
        $byFile = [];
        foreach ($words as $word) {
            $byFile[strlen($word)][] = $word;
        }

        $dir = $this->getSaveFolder();
        $ok = true;
        foreach ($byFile as $length => $list) {
            $file = $dir . '/' . $length . '.idx';
            $counts = $this->readIndexFile($file);
            foreach ($list as $word) {
                $counts[$word] = ($counts[$word] ?? 0) + 1;
            }

            $content = '';
            foreach ($counts as $word => $count) {
                $content .= $word . ';' . $count . "\n";
            }
            $ok = $this->writeFile($file, $content) && $ok;
        }
        return $ok;
    }

    /**
     * Replace a file atomically, readers never see a partially written file
     *
     * Must be called while holding the lock (the temporary file is shared).
     *
     * @param string $file
     * @param string $content
     * @return bool
     */
    protected function writeFile($file, $content)
    {
        return io_saveFile($file . '.tmp', $content) && io_rename($file . '.tmp', $file);
    }

    /**
     * Name used with io_lock() for all files of the statistics
     *
     * This must not be the name of a file written with io_saveFile(), which
     * locks the file itself: io_lock() is not reentrant and would wait for
     * its stale lock timeout.
     *
     * @return string
     */
    protected function getLockName()
    {
        return $this->getSaveFolder() . '/searchstats.lock';
    }

    /**
     * Check if any search words are stored
     *
     * @return bool
     */
    protected function hasData()
    {
        return (bool)glob($this->getSaveFolder() . '/*.idx');
    }

    /**
     * Read the meta data file
     *
     * @return array
     */
    protected function readMeta()
    {
        $file = $this->getSaveFolder() . '/meta.json';
        if (!is_file($file)) return [];
        $meta = json_decode((string)io_readFile($file, false), true);
        return is_array($meta) ? $meta : [];
    }

    /**
     * Read one index file
     *
     * @param string $file
     * @return array word => count
     */
    protected function readIndexFile($file)
    {
        $words = [];
        if (!is_file($file)) return $words;

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $parts = explode(';', $line, 2);
            if (count($parts) !== 2 || $parts[0] === '' || !ctype_digit($parts[1])) continue;
            $words[$parts[0]] = (int)$parts[1];
        }
        return $words;
    }
}
