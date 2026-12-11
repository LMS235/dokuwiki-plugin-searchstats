<?php

/**
 * SearchStats Plugin: records the search words and displays stats in the admin section
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Michael Schuh <mike.schuh@gmx.at>
 */

use dokuwiki\Extension\AdminPlugin;
use dokuwiki\Form\Form;

class admin_plugin_searchstats extends AdminPlugin
{
    /** @var array word => count */
    protected $wordArray = [];

    /** @var array ['since' => int|null, 'last' => int|null] */
    protected $period = ['since' => null, 'last' => null];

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
        global $INPUT;

        /** @var helper_plugin_searchstats $helper */
        $helper = plugin_load('helper', 'searchstats');
        if (!$helper) return;

        if ($INPUT->post->has('searchstats_reset') && checkSecurityToken()) {
            if (!auth_isadmin()) {
                msg($this->getLang('reset_denied'), -1);
            } elseif (!$INPUT->post->bool('confirm')) {
                msg($this->getLang('reset_confirm_missing'), -1);
            } elseif ($helper->reset()) {
                msg($this->getLang('reset_done'), 1);
            } else {
                msg($this->getLang('reset_failed'), -1);
            }
        }

        $this->wordArray = $helper->getSearchWordArray();
        $this->period = $helper->getPeriod();
    }

    /** @inheritdoc */
    public function html()
    {
        echo '<h1>' . hsc($this->getLang('menu')) . '</h1>';
        $this->renderPeriod();

        if (!$this->wordArray) {
            echo '<p>' . hsc($this->getLang('nosearchwords')) . '</p>';
            return;
        }

        $this->renderTopChart(10);

        $min = max(1, (int)$this->getConf('searchstats_mincount'));
        $shown = array_filter($this->wordArray, static function ($count) use ($min) {
            return $count >= $min;
        });
        $hidden = count($this->wordArray) - count($shown);
        if ($hidden > 0) {
            echo '<p>' . hsc(sprintf($this->getLang('hidden'), $hidden, $min)) . '</p>';
        }

        echo '<table class="inline">';
        echo '<tr><th class="leftalign">' . hsc($this->getLang('th_word')) . '</th>'
            . '<th>' . hsc($this->getLang('th_count')) . '</th></tr>';
        foreach ($shown as $word => $count) {
            echo '<tr><td>' . hsc((string)$word) . '</td><td class="rightalign">' . (int)$count . '</td></tr>';
        }
        echo '</table>';

        $this->renderResetForm();
    }

    /**
     * Show since when search words are recorded and when the last search was
     *
     * @return void
     */
    protected function renderPeriod()
    {
        $since = $this->period['since'] ? dformat($this->period['since']) : $this->getLang('since_unknown');
        $last = $this->period['last'] ? dformat($this->period['last']) : '-';
        echo '<p>' . hsc(sprintf($this->getLang('period'), $since, $last)) . '</p>';
    }

    /**
     * Form to delete all recorded search words (admins only)
     *
     * @return void
     */
    protected function renderResetForm()
    {
        global $ID;
        if (!auth_isadmin()) return;

        $form = new Form(['method' => 'post']);
        $form->setHiddenField('id', $ID);
        $form->setHiddenField('do', 'admin');
        $form->setHiddenField('page', 'searchstats');
        $form->addFieldsetOpen($this->getLang('reset'));
        $form->addCheckbox('confirm', $this->getLang('reset_confirm'));
        $form->addButton('searchstats_reset', $this->getLang('reset'))->attr('type', 'submit');
        $form->addFieldsetClose();
        echo $form->toHTML();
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
            // only the bar width is dynamic, everything else is in style.css
            $width = max(1, (int)round($count / $max * 100));
            echo '<tr><td>' . hsc((string)$word) . '</td>'
                . '<td class="bar"><div style="width:' . $width . '%" title="' . (int)$count . '"></div></td>'
                . '<td class="rightalign">' . (int)$count . '</td></tr>';
        }
        echo '</table>';
    }
}
