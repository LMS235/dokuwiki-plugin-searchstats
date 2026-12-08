<?php

/**
 * SearchStats Plugin: records the search words and displays stats in the admin section
 *
 * Words are stored in one file per word length ("<length>.idx"), one
 * "word;count" entry per line, in the configured save folder.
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
    public function _getSaveFolder()
    {
        return $this->getSaveFolder();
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
