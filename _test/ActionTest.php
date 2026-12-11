<?php

namespace dokuwiki\plugin\searchstats\test;

use dokuwiki\Extension\Event;
use DokuWikiTest;

/**
 * Tests for recording the words of a fulltext search
 *
 * @group plugin_searchstats
 * @group plugins
 */
class ActionTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['searchstats'];

    /** @var \helper_plugin_searchstats */
    protected $helper;

    public function setUp(): void
    {
        global $conf;
        parent::setUp();

        $conf['plugin']['searchstats']['searchstats_savefolder'] = $conf['savedir'] . '/searchstats_test_' . uniqid();
        $this->helper = plugin_load('helper', 'searchstats');
    }

    /**
     * Trigger the event of a fulltext search without running the search
     *
     * @param string $query
     */
    protected function search($query): void
    {
        $data = ['query' => $query];
        Event::createAndTrigger('SEARCH_QUERY_FULLPAGE', $data, static function () {
            return [];
        });
    }

    public function testSearchIsRecorded(): void
    {
        $this->search('Hello world');
        $this->search('hello');

        $words = $this->helper->getSearchWordArray();
        $this->assertSame(2, $words['hello']);
        $this->assertSame(1, $words['world']);
    }

    public function testExcludedWordsAndNamespacesAreNotRecorded(): void
    {
        $this->search('wiki -spam @ns:sub');

        $this->assertSame(['wiki' => 1], $this->helper->getSearchWordArray());
    }

    public function testEmptySearchIsIgnored(): void
    {
        $this->search('   ');
        $this->assertSame([], $this->helper->getSearchWordArray());
    }

    public function testDocsearchIndexIsIgnored(): void
    {
        global $conf;

        $indexdir = $conf['indexdir'];
        $conf['indexdir'] = $conf['savedir'] . '/docsearch/index';
        $this->search('twice');
        $conf['indexdir'] = $indexdir;

        $this->assertSame([], $this->helper->getSearchWordArray());
    }
}
