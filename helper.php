<?php

/**
 * SearchStats Plugin: records the search words and displays stats in the admin section
 *
 * Words are stored in one file per word length ("<length>.idx"), one
 * "word;count" entry per line, in the configured save folder. The time
 * range of the statistics is kept in "meta.json" in the same folder.
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Michael Schuh <mike.schuh@gmx.at>
 */

use dokuwiki\Extension\Plugin;

class helper_plugin_searchstats extends Plugin
{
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
            $words = array_slice($words, 0, (int)$amount, true);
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
        global $conf;

        $word = trim(str_replace([';', "\n", "\r"], '', $word));
        if ($word === '') return false;

        $dir = $this->getSaveFolder();
        if (!io_mkdir_p($dir)) return false;

        $file = $dir . '/' . strlen($word) . '.idx';

        io_lock($file); // concurrent searches must not lose counts
        $words = $this->readIndexFile($file);
        $words[$word] = ($words[$word] ?? 0) + 1;

        $content = '';
        foreach ($words as $w => $count) {
            $content .= $w . ';' . $count . "\n";
        }
        $ok = io_saveFile($file . '.tmp', $content) && io_rename($file . '.tmp', $file);
        io_unlock($file);

        if ($ok && !empty($conf['fperm'])) chmod($file, $conf['fperm']);
        return $ok;
    }

    /**
     * Record the words of one search and update the time range
     *
     * @param string[] $words
     * @return bool
     */
    public function recordSearch($words)
    {
        $dir = $this->getSaveFolder();
        if (!io_mkdir_p($dir)) return false;

        $file = $dir . '/meta.json';
        io_lock($file);
        $meta = $this->readMeta();
        if (!array_key_exists('since', $meta)) {
            // existing statistics from older plugin versions: start is unknown
            $meta['since'] = $this->hasData() ? null : time();
        }

        $ok = true;
        foreach ($words as $word) {
            $ok = $this->addSearchWord((string)$word) && $ok;
        }

        $meta['last'] = time();
        $ok = io_saveFile($file, json_encode($meta)) && $ok;
        io_unlock($file);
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

        $ok = true;
        foreach (glob($dir . '/*.idx') ?: [] as $file) {
            io_lock($file);
            $ok = @unlink($file) && $ok;
            io_unlock($file);
        }
        $file = $dir . '/meta.json';
        io_lock($file);
        $ok = io_saveFile($file, json_encode(['since' => time(), 'last' => null])) && $ok;
        io_unlock($file);
        return $ok;
    }

    /**
     * Get the absolute save folder
     *
     * Relative paths in the configuration are resolved against the DokuWiki directory.
     *
     * @return string
     */
    public function getSaveFolder()
    {
        $dir = rtrim((string)$this->getConf('searchstats_savefolder'), '/');
        if ($dir === '') $dir = 'data/index/searchstats';
        if ($dir[0] !== '/') $dir = DOKU_INC . $dir;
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
