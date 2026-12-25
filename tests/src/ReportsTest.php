<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

final class ReportsTest extends TestCase
{
    private const PAGE = 'admin/reports/view.php';

    protected function setUp(): void
    {
        parent::setUp();

        // The first request after the installation creates the tables
        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM reports');
        $this->app->query('DELETE FROM blocked_files');
    }

    private function report(string $id, array $fields = []): string
    {
        $guest = $this->guest();

        return $guest->post('actions/reportabuse.php', $fields + [
            'csrf' => $guest->token("reportabuse.php?file_id={$id}"), 'fileid' => $id, 'website' => '',
            'emailaddress' => 'someone@example.com', 'abusetype' => 'illegal', 'fileabusenote' => 'This is <b>bad</b>',
        ])->location;
    }

    private function act(array $fields): Response
    {
        return $this->admin()->submit('admin/reports/actions/update.php', $fields, self::PAGE);
    }

    private function results(): array
    {
        return array_column($this->app->query('SELECT result FROM reports ORDER BY id'), 'result');
    }

    public function testReportAppearsInTheAdminPanel(): void
    {
        $id = $this->loggedInUser('bob')->upload('holiday & sun.txt')->json('file_id');
        self::assertStringContainsString('msg=report_sent', $this->report($id));
        $this->report($id, ['fileabusenote' => 'Second report', 'abusetype' => 'copyright']);

        $page = $this->admin()->get(self::PAGE)->body;
        self::assertSame(1, substr_count($page, 'class="panel report"'), 'Reports of one file are together');
        self::assertStringContainsString('holiday &amp; sun.txt', $page);
        self::assertStringContainsString('This is &lt;b&gt;bad&lt;/b&gt;', $page);
        self::assertStringContainsString('Second report', $page);
        self::assertStringContainsString('mailto:someone@example.com', $page);
        self::assertStringContainsString('>bob</a>', $page);

        self::assertStringContainsString('class="nav-count number">1<', $this->admin()->get('admin/users/view.php')->body);
        self::assertStringContainsString(self::PAGE, $this->admin()->get('admin/index.php')->body);
        self::assertStringContainsString("{$this->app->url}/" . self::PAGE, $this->app->mails()[0]);
    }

    public function testReportIsStoredIfTheEmailFails(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        // Nothing listens on this port
        $this->setting('smtp_host', '127.0.0.1');
        $this->setting('smtp_port', '1');
        $this->setting('smtp_status', '1');

        self::assertStringContainsString('msg=report_sent', $this->report($id));
        self::assertCount(1, $this->results());
    }

    public function testReportIsSentIfItCannotBeStored(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $this->app->query('RENAME TABLE reports TO reports_away');

        try {
            self::assertStringContainsString('msg=report_sent', $this->report($id));
            self::assertCount(1, $this->app->mails());
            self::assertSame(200, $this->admin()->get('admin/index.php')->status);
        } finally {
            $this->app->query('RENAME TABLE reports_away TO reports');
            file_put_contents($this->app->path('php_logs.log'), '');
        }
    }

    public function testFileCanBeBlocked(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload('one.txt', 'one')->json('file_id');
        $other = $bob->upload('two.txt', 'two')->json('file_id');
        $this->report($id);
        $this->report($id);
        $this->report($other);

        self::assertStringContainsString('msg=file_blocked', $this->act(['action' => 'block', 'file_id' => $id])->location);

        self::assertSame(['blocked', 'blocked', null], $this->results());
        self::assertSame(404, $this->guest()->get("download.php?file_id={$id}")->status);
        self::assertSame(200, $this->guest()->get("download.php?file_id={$other}")->status);
        self::assertSame('admin', $this->app->value("SELECT closed_by FROM reports WHERE result = 'blocked' LIMIT 1"));
    }

    public function testBlockingAlsoClosesTheReportsOfCopies(): void
    {
        $id = $this->loggedInUser('bob')->upload('one.txt', 'same')->json('file_id');
        $copy = $this->loggedInUser('eve')->upload('copy.txt', 'same')->json('file_id');
        $this->report($id);
        $this->report($copy);

        $this->act(['action' => 'block', 'file_id' => $id]);

        self::assertSame(['blocked', 'blocked'], $this->results());
    }

    public function testAllTimesHaveTheTimezoneOfTheWebsite(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $this->report($id);
        $this->act(['action' => 'block', 'file_id' => $id]);

        $times = $this->app->query('SELECT r.created_at, r.closed_at, b.created_at AS blocked_at, f.uploaded_at FROM reports r, blocked_files b, files f')[0];

        foreach ($times as $name => $time) {
            self::assertEqualsWithDelta(strtotime($times['uploaded_at']), strtotime($time), 60, $name);
        }
    }

    public function testFileCanBeDeleted(): void
    {
        $id = $this->loggedInUser('bob')->upload('one.txt')->json('file_id');
        $this->report($id);

        $page = $this->act(['action' => 'delete', 'file_id' => $id])->location;

        self::assertStringContainsString('alert-success', $this->admin()->get($page)->body);
        self::assertSame(['deleted'], $this->results());
        self::assertSame(0, $this->countFiles());
        self::assertSame([], $this->filesOnDisk('bob'));
        self::assertStringContainsString('one.txt', $this->admin()->get(self::PAGE . '?status=closed')->body, 'The name is still known');
    }

    public function testReportCanBeDismissedAndReopened(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $this->report($id);

        $this->act(['action' => 'dismiss', 'file_id' => $id]);
        self::assertSame(['dismissed'], $this->results());
        self::assertSame(200, $this->guest()->get("download.php?file_id={$id}")->status);
        self::assertStringNotContainsString('nav-count', $this->admin()->get(self::PAGE)->body);

        $this->act(['reopen' => $this->app->value('SELECT id FROM reports')]);
        self::assertSame([null], $this->results());

        // Only dismissed reports can be opened again
        $this->act(['action' => 'block', 'file_id' => $id]);
        $this->act(['reopen' => $this->app->value('SELECT id FROM reports')]);
        self::assertSame(['blocked'], $this->results());
    }

    public function testReportsAreClosedFromTheFilesPage(): void
    {
        $bob = $this->loggedInUser('bob');
        [$first, $second] = [$bob->upload('1.txt', 'one')->json('file_id'), $bob->upload('2.txt', 'two')->json('file_id')];
        $this->report($first);
        $this->report($second);

        $this->admin()->submit('admin/files/actions/block.php', ['block' => $first], 'admin/files/view.php');
        $this->admin()->submit('admin/files/actions/delete.php', ['fileid' => [$second]], 'admin/files/view.php');

        self::assertSame(['blocked', 'deleted'], $this->results());
    }

    public function testReportOfAFileThatIsGoneCanOnlyBeDismissed(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload('gone.txt')->json('file_id');
        $this->report($id);
        $bob->submit('profile/actions/delete.php', ['fileid' => [$id]], 'profile/my_files.php');

        $page = $this->admin()->get(self::PAGE)->body;
        self::assertStringContainsString('gone.txt', $page);
        self::assertStringNotContainsString('value="block"', $page);
        self::assertStringContainsString('msg=error', $this->act(['action' => 'block', 'file_id' => $id])->location);
        self::assertStringContainsString('msg=report_dismissed', $this->act(['action' => 'dismiss', 'file_id' => $id])->location);
    }

    public function testOnlyClosedReportsCanBeDeleted(): void
    {
        $bob = $this->loggedInUser('bob');
        [$first, $second] = [$bob->upload('1.txt', 'one')->json('file_id'), $bob->upload('2.txt', 'two')->json('file_id')];
        $this->report($first);
        $this->report($second);
        $this->act(['action' => 'dismiss', 'file_id' => $first]);

        $this->act(['reportid' => array_column($this->app->query('SELECT id FROM reports'), 'id')]);

        self::assertSame([null], $this->results());
    }

    public function testListsHavePages(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->app->query("INSERT INTO reports (file_id, filename, reporter, type, reason) VALUES (?, ?, 'a@example.com', 'x', '')", ["id{$i}", "file{$i}.txt"]);
        }

        $first = $this->admin()->get(self::PAGE)->body;
        self::assertSame(10, substr_count($first, 'class="panel report"'));
        self::assertStringContainsString('file12.txt', $first);
        self::assertSame(2, substr_count($this->admin()->get(self::PAGE . '?page=2')->body, 'class="panel report"'));

        $this->app->query("UPDATE reports SET closed_at = NOW(), result = 'dismissed'");
        self::assertSame(12, substr_count($this->admin()->get(self::PAGE . '?status=closed&page=99')->body, 'name="reportid[]"'));
    }

    public function testActionsNeedAnAdminAndAToken(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $this->report($id);

        $bob->submit('admin/reports/actions/update.php', ['action' => 'dismiss', 'file_id' => $id], 'index.php');
        $this->admin()->post('admin/reports/actions/update.php', ['csrf' => 'wrong', 'action' => 'delete', 'file_id' => $id]);
        self::assertSame('index.php', $bob->get(self::PAGE)->location);

        self::assertSame([null], $this->results());
        self::assertSame(1, $this->countFiles());
    }
}
