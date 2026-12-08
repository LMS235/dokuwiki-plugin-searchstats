<?php

namespace dokuwiki\plugin\searchstats\test;

use DokuWikiTest;

/**
 * Tests for the storage of the searchstats plugin
 *
 * @group plugin_searchstats
 * @group plugins
 */
class HelperTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['searchstats'];

    /** @var \helper_plugin_searchstats */
    protected $helper;

    /** @var string */
    protected $dir;

    public function setUp(): void
    {
        global $conf;
        parent::setUp();

        $this->dir = $conf['savedir'] . '/searchstats_test_' . uniqid();
        $conf['plugin']['searchstats']['searchstats_savefolder'] = $this->dir;
        $this->helper = plugin_load('helper', 'searchstats');
    }

    public function testRecordSearch(): void
    {
        $this->assertTrue($this->helper->recordSearch(['wiki', 'syntax']));
        $this->assertTrue($this->helper->recordSearch(['wiki', 'plugin']));

        $this->assertSame(
            ['wiki' => 2, 'syntax' => 1, 'plugin' => 1],
            $this->helper->getSearchWordArray()
        );
        $this->assertSame(['wiki' => 2], $this->helper->getSearchWordArray(1));
    }

    public function testRecordSearchCleansWords(): void
    {
        $long = str_repeat('x', \helper_plugin_searchstats::MAX_WORD_LENGTH + 1);
        $this->helper->recordSearch(['dup', 'dup', '', '  ', "semi;colon", "line\nbreak", $long, '42', ['array']]);

        $words = $this->helper->getSearchWordArray();
        $this->assertSame(1, $words['dup']);
        $this->assertSame(1, $words['semicolon']);
        $this->assertSame(1, $words['linebreak']);
        $this->assertSame(1, $words['42']);
        $this->assertArrayNotHasKey($long, $words);
        $this->assertCount(4, $words);
    }

    public function testRecordSearchLimitsWordCount(): void
    {
        $words = [];
        for ($i = 0; $i < \helper_plugin_searchstats::MAX_WORDS_PER_SEARCH + 10; $i++) {
            $words[] = 'word' . $i;
        }
        $this->helper->recordSearch($words);

        $this->assertCount(\helper_plugin_searchstats::MAX_WORDS_PER_SEARCH, $this->helper->getSearchWordArray());
    }

    public function testRecordSearchWithoutValidWords(): void
    {
        $this->assertFalse($this->helper->recordSearch(['', ' ']));
        $this->assertSame([], $this->helper->getSearchWordArray());
        $this->assertSame(['since' => null, 'last' => null], $this->helper->getPeriod());
    }

    /**
     * Regression: the lock of recordSearch() made io_saveFile() wait for the
     * stale lock timeout (3 seconds) on every search
     */
    public function testRecordSearchIsFast(): void
    {
        $start = microtime(true);
        for ($i = 0; $i < 5; $i++) {
            $this->helper->recordSearch(['speed', 'test' . $i]);
        }
        $this->assertLessThan(2.0, microtime(true) - $start);
        $this->assertSame(5, $this->helper->getSearchWordArray()['speed']);
    }

    public function testAddSearchWord(): void
    {
        $this->assertTrue($this->helper->addSearchWord('single'));
        $this->assertTrue($this->helper->addSearchWord('single'));
        $this->assertFalse($this->helper->addSearchWord(''));
        $this->assertSame(['single' => 2], $this->helper->getSearchWordArray());
    }

    public function testPeriod(): void
    {
        $this->assertSame(['since' => null, 'last' => null], $this->helper->getPeriod());

        $before = time();
        $this->helper->recordSearch(['time']);
        $period = $this->helper->getPeriod();
        $this->assertGreaterThanOrEqual($before, $period['since']);
        $this->assertGreaterThanOrEqual($period['since'], $period['last']);
    }

    public function testPeriodOfLegacyData(): void
    {
        // statistics written by older plugin versions have no meta.json
        io_saveFile($this->dir . '/6.idx', "legacy;7\n");
        $this->helper->recordSearch(['legacy']);

        $this->assertNull($this->helper->getPeriod()['since']);
        $this->assertSame(['legacy' => 8], $this->helper->getSearchWordArray());
    }

    public function testReadIgnoresBrokenLines(): void
    {
        io_saveFile($this->dir . '/4.idx', "good;3\nbroken\n;5\nbad;x\nok;-1\n");
        $this->assertSame(['good' => 3], $this->helper->getSearchWordArray());
    }

    public function testReset(): void
    {
        $this->helper->recordSearch(['gone']);
        $this->assertTrue($this->helper->reset());

        $this->assertSame([], $this->helper->getSearchWordArray());
        $this->assertNotNull($this->helper->getPeriod()['since']);
        $this->assertNull($this->helper->getPeriod()['last']);
    }

    public function testSaveFolder(): void
    {
        global $conf;

        $conf['plugin']['searchstats']['searchstats_savefolder'] = 'some/relative/';
        $this->assertSame(DOKU_INC . 'some/relative', $this->helper->getSaveFolder());

        $conf['plugin']['searchstats']['searchstats_savefolder'] = '/abs/path/';
        $this->assertSame('/abs/path', $this->helper->getSaveFolder());

        $conf['plugin']['searchstats']['searchstats_savefolder'] = 'C:\\wiki\\stats';
        $this->assertSame('C:\\wiki\\stats', $this->helper->getSaveFolder());

        $conf['plugin']['searchstats']['searchstats_savefolder'] = '';
        $expected = is_dir(DOKU_INC . \helper_plugin_searchstats::LEGACY_FOLDER)
            ? DOKU_INC . \helper_plugin_searchstats::LEGACY_FOLDER
            : $conf['indexdir'] . '/searchstats';
        $this->assertSame($expected, $this->helper->getSaveFolder());
    }
}
