<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

final class TagsAndCommentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The first request after the installation adds the tables
        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM comments');
        $this->setting('comments_status', '1');
    }

    protected function tearDown(): void
    {
        $this->setting('comments_status', '1');

        parent::tearDown();
    }

    private function saveTags(Browser $browser, string $id, mixed $tags): Response
    {
        return $browser->submit('actions/update_file.php?action=tags', ['file_id' => $id, 'tags' => $tags], 'index.php');
    }

    private function tags(string $id): array
    {
        return json_decode($this->app->value('SELECT tags FROM files WHERE file_id = ?', [$id]) ?? '[]', true);
    }

    private function comment(Browser $browser, string $id, mixed $text, array $fields = []): string
    {
        return $browser->submit('actions/comment.php', $fields + ['file_id' => $id, 'text' => $text], 'index.php')->location;
    }

    private function countComments(): int
    {
        return (int) $this->app->value('SELECT COUNT(*) FROM comments');
    }

    // ---- Tags

    public function testTagsAreCleaned(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');

        foreach (
            [
            'work, 2026 ,#invoice' => ['work', '2026', 'invoice'],
            'Work, WORK, work' => ['Work'],
            ' , ,,' => [],
            'عمل، فواتير' => ['عمل', 'فواتير'],
            "C# \"x\\y\"\t100% a_b" => ['C# x y 100% a_b'],
            str_repeat('ä', 50) => [str_repeat('ä', 30)],
            ] as $input => $expected
        ) {
            self::assertStringContainsString('msg=tags_saved', $this->saveTags($bob, $id, $input)->location);
            // The page is read, because the tests can have another connection charset than Uploady
            self::assertStringContainsString('<input value="' . implode(', ', $expected) . '"', $bob->get("edit.php?file_id={$id}")->body);
            $this->app->query('UPDATE files SET tags = NULL');
        }

        $this->saveTags($bob, $id, 'keep');
        self::assertStringContainsString('msg=tags_limit', $this->saveTags($bob, $id, implode(',', range(1, 11)))->location);
        self::assertSame(['keep'], $this->tags($id));
        self::assertStringContainsString('msg=tags_saved', $this->saveTags($bob, $id, implode(',', range(1, 10)))->location);
        $this->saveTags($bob, $id, ['a' => 'b']);
        self::assertSame([], $this->tags($id));
    }

    public function testFilesAreFilteredByTag(): void
    {
        $bob = $this->loggedInUser('bob');
        $ids = [];

        foreach (['a_b' => 'one.txt', 'aXb' => 'two.txt', '100%' => 'three.txt', '2026' => 'four.txt', 'año' => 'five.txt', 'ano' => 'six.txt'] as $tag => $name) {
            $ids[$tag] = $bob->upload($name, $name)->json('file_id');
            $this->saveTags($bob, $ids[$tag], (string) $tag);
        }

        foreach (['a_b' => 'one.txt', '100%' => 'three.txt', '2026' => 'four.txt', 'año' => 'five.txt'] as $tag => $name) {
            $page = $bob->get('profile/my_files.php?tag=' . urlencode((string) $tag))->body;
            self::assertStringContainsString("row_{$ids[$tag]}", $page);
            self::assertSame(1, substr_count($page, 'row-check"'), "Only {$name} has this tag");
        }

        self::assertStringNotContainsString('row-check"', $bob->get('profile/my_files.php?tag=unknown')->body);
        self::assertSame(200, $bob->get('profile/my_files.php?tag[]=x')->status);
        self::assertSame(200, $bob->get('profile/my_files.php?tag=%FF')->status);
        self::assertSame(6, substr_count($bob->get('profile/my_files.php')->body, 'row-check"'));
    }

    public function testTagsArePrivate(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $this->saveTags($bob, $id, 'secretclient');
        $eve = $this->loggedInUser('eve');

        foreach ([$this->guest(), $eve] as $browser) {
            self::assertStringNotContainsString('secretclient', $browser->get("download.php?file_id={$id}")->body);
            self::assertStringNotContainsString('secretclient', $browser->get("api/list/{$id}")->body);
        }

        self::assertStringNotContainsString('secretclient', $eve->get('profile/my_files.php')->body);
        $this->saveTags($eve, $id, 'changed');
        $eve->submit('profile/actions/tag.php', ['fileid' => [$id], 'tags' => 'changed'], 'index.php');
        self::assertSame(['secretclient'], $this->tags($id));

        self::assertStringContainsString('secretclient', $this->admin()->get('admin/files/view.php?tag=secretclient')->body);
    }

    public function testSeveralFilesAreTaggedAtOnce(): void
    {
        $bob = $this->loggedInUser('bob');
        $ids = [$bob->upload('1.txt', 'one')->json('file_id'), $bob->upload('2.txt', 'two')->json('file_id')];
        $this->saveTags($bob, $ids[0], 'Work');
        $send = fn(array $fields) => $bob->submit('profile/actions/tag.php', $fields + ['fileid' => $ids], 'profile/my_files.php')->location;

        self::assertStringContainsString('msg=tags_saved', $send(['tags' => 'work, new']));
        self::assertSame([['Work', 'new'], ['Work', 'new']], array_map($this->tags(...), $ids), 'The spelling that is already used stays');

        $send(['tags' => 'WORK', 'remove' => '1']);
        self::assertSame([['new'], ['new']], array_map($this->tags(...), $ids));

        $this->saveTags($bob, $ids[0], implode(',', range(1, 10)));
        self::assertStringContainsString('msg=tags_limit', $send(['tags' => 'eleven']));
        self::assertSame(['new', 'eleven'], $this->tags($ids[1]));
        self::assertSame(2, $this->countFiles(), 'The form can also delete files');

        self::assertStringContainsString('msg=csrf', $bob->post('profile/actions/tag.php', ['csrf' => 'x', 'fileid[0]' => $ids[1], 'tags' => 'no'])->location);
    }

    public function testTagsAreEscaped(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $this->saveTags($bob, $id, "<img src=x onerror='1'>");

        foreach (['profile/my_files.php', "edit.php?file_id={$id}"] as $page) {
            self::assertStringNotContainsString('<img src=x', $bob->get($page)->body);
        }

        self::assertStringNotContainsString('<img src=x', $this->admin()->get('admin/files/view.php')->body);
    }

    // ---- Comments

    public function testUsersCanCommentAndEveryoneCanRead(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $page = "download.php?file_id={$id}";
        self::assertStringNotContainsString('id="comments"', $this->guest()->get($page)->body, 'Guests do not see an empty list');

        $eve = $this->loggedInUser('eve');
        self::assertStringContainsString('msg=comment_added#comments', $this->comment($eve, $id, "Looks good!\r\n\r\n\r\n\r\n<script>alert(1)</script> &lt;b&gt; \u{1F44D}"));

        $body = $this->guest()->get($page)->body;
        self::assertStringContainsString("Looks good!<br />\n<br />\n&lt;script&gt;alert(1)&lt;/script&gt; &amp;lt;b&amp;gt; \u{1F44D}", $body);
        self::assertStringContainsString('eve', $body);
        self::assertStringNotContainsString('name="text"', $body);
        self::assertStringNotContainsString('name="delete"', $body);
        self::assertStringContainsString('#comments"', $this->browserOf('bob')->get('profile/my_files.php')->body);
    }

    private function browserOf(string $username): Browser
    {
        $browser = $this->guest();
        $browser->login($username);

        return $browser;
    }

    public function testGuestsCannotComment(): void
    {
        $this->setting('public_upload', '1');
        $guest = $this->guest();
        $id = $guest->upload()->json('file_id');

        self::assertSame('login.php', $this->comment($guest, $id, 'Hello'));
        self::assertSame(0, $this->countComments());
    }

    public function testInvalidCommentsAreRejected(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');

        foreach (['', "  \n ", "\u{200B}\u{200B}", str_repeat('a', 1001), "\xFF\xFE"] as $text) {
            self::assertStringContainsString('msg=comment_length', $this->comment($bob, $id, $text));
        }

        self::assertStringContainsString('msg=csrf_error', $bob->post('actions/comment.php', ['csrf' => 'x', 'file_id' => $id, 'text' => 'Hello'])->location);
        self::assertSame('index.php', $this->comment($bob, 'unknown', 'Hello'));
        self::assertSame(0, $this->countComments());
        self::assertStringContainsString('msg=comment_added', $this->comment($bob, $id, str_repeat('ä', 1000)));
    }

    public function testCommentsFollowTheRulesOfTheFile(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $this->comment($bob, $id, 'only for friends');
        $bob->submit('actions/update_file.php?action=password', ['file_id' => $id, 'password' => 'secret123'], "edit.php?file_id={$id}");
        $eve = $this->loggedInUser('eve');

        self::assertStringNotContainsString('only for friends', $eve->get("download.php?file_id={$id}")->body);
        $this->comment($eve, $id, 'Let me in');
        self::assertSame(1, $this->countComments());

        $eve->submit("download.php?file_id={$id}", ['password' => 'secret123'], "download.php?file_id={$id}");
        self::assertStringContainsString('only for friends', $eve->get("download.php?file_id={$id}")->body);
        $this->comment($eve, $id, 'Thanks');
        self::assertSame(2, $this->countComments());

        $this->app->query('UPDATE files SET is_banned = 1');
        $this->comment($eve, $id, 'Blocked');
        $this->comment($bob, $id, 'Blocked');
        self::assertSame(2, $this->countComments());
    }

    public function testCommentsCanBeTurnedOff(): void
    {
        $bob = $this->loggedInUser('bob');
        $eve = $this->loggedInUser('eve');
        $id = $bob->upload()->json('file_id');
        $this->comment($eve, $id, 'first comment');
        $page = "download.php?file_id={$id}";

        $save = fn(int $value, Browser $browser) => $browser->submit('actions/update_file.php?action=comments', ['file_id' => $id, 'comments' => $value], 'index.php');
        $save(0, $eve);
        self::assertStringContainsString('first comment', $this->guest()->get($page)->body, 'Only the owner can do this');

        $save(0, $bob);
        self::assertStringNotContainsString('first comment', $this->guest()->get($page)->body);
        $this->comment($eve, $id, 'second');
        self::assertSame(1, $this->countComments());

        $save(1, $bob);
        self::assertStringContainsString('first comment', $this->guest()->get($page)->body);

        $this->admin()->submit('admin/settings/actions/edit.php', ['comments_status' => 0], 'admin/settings/view.php');
        self::assertStringNotContainsString('first comment', $this->guest()->get($page)->body);
        self::assertStringNotContainsString('action=comments', $bob->get("edit.php?file_id={$id}")->body);
        $this->comment($eve, $id, 'third');
        self::assertSame(1, $this->countComments());
    }

    public function testWhoCanDeleteAComment(): void
    {
        $bob = $this->loggedInUser('bob');
        $eve = $this->loggedInUser('eve');
        $mallory = $this->loggedInUser('mallory');
        $id = $bob->upload('report.txt')->json('file_id');
        $other = $mallory->upload('own.txt', 'own')->json('file_id');
        $delete = function (Browser $browser, string $file) use ($eve, $id) {
            $this->app->query('DELETE FROM comments');
            $this->comment($eve, $id, 'Hello');
            $this->comment($browser, $file, '', ['delete' => $this->app->value('SELECT id FROM comments')]);

            return $this->countComments();
        };

        self::assertSame(1, $delete($mallory, $id));
        self::assertSame(1, $delete($mallory, $other), 'The owner of another file');
        self::assertSame(0, $delete($eve, $id), 'The author');
        self::assertSame(0, (int) $this->app->value("SELECT COUNT(*) FROM activity_log WHERE action = 'comment_deleted' AND subject = 'report.txt'"));
        self::assertSame(0, $delete($bob, $id), 'The owner');
        self::assertSame(0, $delete($this->admin(), $id), 'An admin');
        self::assertSame(2, (int) $this->app->value("SELECT COUNT(*) FROM activity_log WHERE action = 'comment_deleted' AND subject = 'report.txt'"));
        $this->app->query("DELETE FROM activity_log WHERE action = 'comment_deleted'");
    }

    public function testCommentsAreLimited(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');

        for ($i = 0; $i < 10; $i++) {
            $this->comment($bob, $id, "Comment {$i}");
        }

        self::assertStringContainsString('msg=comment_limit', $this->comment($bob, $id, 'One more'));
        self::assertSame(10, $this->countComments());
    }

    public function testLongListsHavePages(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');

        for ($i = 1; $i <= 25; $i++) {
            $this->app->query('INSERT INTO comments (file_id, user_id, text) VALUES (?, ?, ?)', [$id, $this->user('bob', 'id'), "number-{$i}-"]);
        }

        $first = $bob->get("download.php?file_id={$id}")->body;
        self::assertStringContainsString('number-25-', $first);
        self::assertStringNotContainsString('number-5-', $first);
        $second = $bob->get("download.php?file_id={$id}&comments=2")->body;
        self::assertStringContainsString('number-1-', $second);
        self::assertStringNotContainsString('number-6-', $second);

        foreach (['99', '-1', 'x'] as $page) {
            self::assertStringContainsString('number-', $bob->get("download.php?file_id={$id}&comments={$page}")->body);
        }
    }

    public function testCommentsAreDeletedWithTheirFileAndTheirAuthor(): void
    {
        $bob = $this->loggedInUser('bob');
        $eve = $this->loggedInUser('eve');
        $admin = $this->admin();
        $upload = function (string $name) use ($bob, $eve) {
            $id = $bob->upload($name, $name)->json('file_id');
            $this->comment($eve, $id, 'Hello');

            return $id;
        };

        $bob->submit('actions/delete_file.php', ['file_id' => $upload('1.txt')], 'index.php');
        self::assertSame(0, $this->countComments());
        $bob->submit('profile/actions/delete.php', ['fileid' => [$upload('2.txt')]], 'profile/my_files.php');
        self::assertSame(0, $this->countComments());
        $admin->submit('admin/files/actions/delete.php', ['fileid' => [$upload('3.txt')]], 'admin/files/view.php');
        self::assertSame(0, $this->countComments());

        $upload('4.txt');
        $admin->submit('admin/users/actions/delete.php', ['userid' => [$this->user('eve', 'id')]], 'admin/users/view.php');
        self::assertSame(0, $this->countComments());
    }

    /**
     * Nothing was deleted, but it was recorded and the comments must stay
     */
    public function testFilesOfOthersCannotBeDeleted(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload('private.txt')->json('file_id');
        $this->comment($bob, $id, 'Hello');
        $this->app->query("DELETE FROM activity_log WHERE action = 'file_deleted'");

        $this->loggedInUser('eve')->submit('profile/actions/delete.php', ['fileid' => [$id]], 'index.php');

        self::assertSame(1, $this->countFiles());
        self::assertSame(1, $this->countComments());
        self::assertSame(0, (int) $this->app->value("SELECT COUNT(*) FROM activity_log WHERE action = 'file_deleted'"));
    }
}
