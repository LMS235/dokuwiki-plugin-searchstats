<?php

/**
 * SearchStats Plugin: records the search words and displays stats in the admin section
 *
 * @license GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author  Michael Schuh <mike.schuh@gmx.at>
 */

use dokuwiki\Extension\ActionPlugin;
use dokuwiki\Extension\Event;
use dokuwiki\Extension\EventHandler;
use dokuwiki\Search\Query\QueryParser;

class action_plugin_searchstats extends ActionPlugin
{
    /** @inheritdoc */
    public function register(EventHandler $controller)
    {
        $controller->register_hook('SEARCH_QUERY_FULLPAGE', 'BEFORE', $this, 'getSearchWords');
    }

    /**
     * Record the words of a fulltext search
     *
     * @param Event $event SEARCH_QUERY_FULLPAGE
     * @param mixed $param not used
     * @return void
     */
    public function getSearchWords(Event $event, $param)
    {
        global $conf;

        // the docsearch plugin runs a second fulltext search on its own index
        // (conf indexdir is switched to <savedir>/docsearch/index) - don't count it twice
        if (strpos(str_replace('\\', '/', (string)$conf['indexdir']), '/docsearch/') !== false) return;

        $query = $event->data['query'] ?? '';
        if (!is_string($query) || trim($query) === '') return;

        if (class_exists(QueryParser::class)) {
            $parsed = (new QueryParser())->convert($query);
        } else {
            // DokuWiki releases before the search refactoring
            $parsed = ft_queryParser(idx_get_indexer(), $query);
        }
        if (empty($parsed['words']) || !is_array($parsed['words'])) return;

        // excluded words ("-word") are part of 'words' but were not searched for
        $words = array_diff($parsed['words'], (array)($parsed['not'] ?? []));
        if (!$words) return;

        /** @var helper_plugin_searchstats $helper */
        $helper = plugin_load('helper', 'searchstats');
        if (!$helper) return;

        $helper->recordSearch($words);
    }
}
