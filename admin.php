<?php

/**
 * SearchStats Plugin: records the search words and displays stats in the admin section
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Michael Schuh <mike.schuh@gmx.at>
 */

use dokuwiki\Extension\AdminPlugin;

class admin_plugin_searchstats extends AdminPlugin
{
    /** @var array word => count */
    protected $wordArray = [];

    /** @inheritdoc */
    public function getMenuSort()
    {
        return 200;
    }

    /** @inheritdoc */
    public function forAdminOnly()
    {
        return false;
    }

    /** @inheritdoc */
    public function handle()
    {
        /** @var helper_plugin_searchstats $helper */
        $helper = plugin_load('helper', 'searchstats');
        $this->wordArray = $helper ? $helper->getSearchWordArray() : [];
    }

    /** @inheritdoc */
    public function html()
    {
        echo '<h1>' . hsc($this->getLang('menu')) . '</h1>';

        if (!$this->wordArray) {
            echo '<p>' . hsc($this->getLang('nosearchwords')) . '</p>';
            return;
        }

        $this->renderTopChart(10);

        echo '<table class="inline">';
        echo '<tr><th class="leftalign">' . hsc($this->getLang('th_word')) . '</th>'
            . '<th>' . hsc($this->getLang('th_count')) . '</th></tr>';
        foreach ($this->wordArray as $word => $count) {
            echo '<tr><td>' . hsc((string)$word) . '</td><td class="rightalign">' . (int)$count . '</td></tr>';
        }
        echo '</table>';
    }

    /**
     * Render a simple bar chart of the most searched words with plain HTML/CSS
     *
     * Replaces the former Google Image Charts API, which was shut down.
     *
     * @param int $amount number of words to show
     * @return void
     */
    protected function renderTopChart($amount)
    {
        $top = array_slice($this->wordArray, 0, $amount, true);
        $max = max($top) ?: 1;

        echo '<h2>' . hsc($this->getLang('top10k')) . '</h2>';
        echo '<table class="inline plugin_searchstats_chart">';
        foreach ($top as $word => $count) {
            $width = max(1, round($count / $max * 100));
            echo '<tr><td>' . hsc((string)$word) . '</td>'
                . '<td style="width:60%"><div style="width:' . $width . '%;'
                . 'background:#A2C180;height:1em" title="' . (int)$count . '"></div></td>'
                . '<td class="rightalign">' . (int)$count . '</td></tr>';
        }
        echo '</table>';
    }
}
