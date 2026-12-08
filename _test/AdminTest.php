<?php

namespace dokuwiki\plugin\searchstats\test;

use DokuWikiTest;

/**
 * Tests for the admin page of the searchstats plugin
 *
 * @group plugin_searchstats
 * @group plugins
 */
class AdminTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['searchstats'];

    public function setUp(): void
    {
        global $conf;
        parent::setUp();

        $conf['plugin']['searchstats']['searchstats_savefolder'] = $conf['savedir'] . '/searchstats_test_' . uniqid();
    }

    /**
     * @return string HTML of the admin page
     */
    protected function renderAdmin(): string
    {
        /** @var \admin_plugin_searchstats $admin */
        $admin = plugin_load('admin', 'searchstats');
        $admin->handle();
        ob_start();
        $admin->html();
        return ob_get_clean();
    }

    public function testEmpty(): void
    {
        $html = $this->renderAdmin();
        $this->assertStringContainsString('<h1>', $html);
        $this->assertStringNotContainsString('<table', $html);
    }

    public function testOutputIsEscaped(): void
    {
        plugin_load('helper', 'searchstats')->recordSearch(['<script>alert(1)</script>', 'safe']);

        $html = $this->renderAdmin();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('plugin_searchstats_chart', $html);
    }

    public function testMinCountHidesRareWords(): void
    {
        global $conf;
        $helper = plugin_load('helper', 'searchstats');
        $helper->recordSearch(['often', 'rare']);
        $helper->recordSearch(['often']);
        $conf['plugin']['searchstats']['searchstats_mincount'] = 2;

        $html = $this->renderAdmin();
        // the list below the chart shows only "often", the chart shows both
        $list = substr($html, strrpos($html, '<table'));
        $this->assertStringContainsString('often', $list);
        $this->assertStringNotContainsString('rare', $list);
    }

    public function testResetFormOnlyForAdmins(): void
    {
        plugin_load('helper', 'searchstats')->recordSearch(['word']);
        $this->assertStringNotContainsString('searchstats_reset', $this->renderAdmin());
    }
}
