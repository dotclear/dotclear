<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Extension;

use Dotclear\Database\MetaRecord;
use Dotclear\Schema\Extension\Blog;
use Dotclear\Schema\Extension\Comment;
use Dotclear\Schema\Extension\Credential;
use Dotclear\Schema\Extension\Log;
use Dotclear\Schema\Extension\Post;
use Dotclear\Schema\Extension\User;
use Dotclear\Interface\Core\AuthInterface;
use PHPUnit\Framework\TestCase;

class RecordHelpersTest extends TestCase
{
    public function testPostMetadataHelpers(): void
    {
        $record = MetaRecord::newFromArray([[
            'post_dt'            => '2024-01-02 03:04:05',
            'post_upddt'         => '2024-01-02 03:06:06',
            'post_creadt'        => '2024-01-01 03:04:05',
            'post_tz'            => 'UTC',
            'post_excerpt_xhtml' => '<p>Excerpt</p>',
            'nb_comment'         => '2',
            'nb_trackback'       => '1',
        ]]);
        $record->extend(Post::class);

        $this->assertSame(strtotime('2024-01-02 03:04:05'), Post::getTS($record));
        $this->assertSame(strtotime('2024-01-02 03:06:06'), Post::getTS($record, 'upddt'));
        $this->assertSame(strtotime('2024-01-01 03:04:05'), Post::getTS($record, 'creadt'));
        $this->assertTrue(Post::isExtended($record));
        $this->assertTrue(Post::hasComments($record));
        $this->assertTrue(Post::hasTrackbacks($record));
        $this->assertTrue(Post::isRepublished($record));
    }

    public function testPostBoundariesDatesAndAuthorHelpers(): void
    {
        $record = MetaRecord::newFromArray([
            ['post_dt' => '2024-01-01 10:00:00', 'post_upddt' => '2024-01-01 10:00:30', 'post_creadt' => '2024-01-01 09:00:00', 'post_tz' => 'UTC', 'user_id' => 'author', 'user_name' => 'Name', 'user_firstname' => 'First', 'user_displayname' => '', 'user_url' => 'https://example.test', 'user_email' => 'a.b@example.test', 'post_id' => 1],
            ['post_dt' => '2024-01-01 11:00:00', 'post_upddt' => '2024-01-01 11:00:00', 'post_creadt' => '2024-01-01 10:00:00', 'post_tz' => 'UTC', 'user_id' => 'author', 'user_name' => 'Name', 'user_firstname' => 'First', 'user_displayname' => '', 'user_url' => '', 'user_email' => 'a.b@example.test', 'post_id' => 2],
            ['post_dt' => '2024-01-02 00:01:00', 'post_upddt' => '2024-01-02 00:01:00', 'post_creadt' => '2024-01-02 00:00:00', 'post_tz' => '', 'user_id' => 'author', 'user_name' => '', 'user_firstname' => 'First', 'user_displayname' => '', 'user_url' => '', 'user_email' => 'a.b@example.test', 'post_id' => 3],
        ]);
        $record->extend(Post::class);
        $record->extend(User::class);

        $this->assertTrue(Post::firstPostOfDay($record));
        $this->assertSame(0, $record->index());
        $this->assertFalse(Post::lastPostOfDay($record));
        $record->index(1);
        $this->assertTrue(Post::lastPostOfDay($record));
        $this->assertFalse(Post::firstPostOfDay($record));
        $this->assertFalse(Post::isRepublished($record));
        $this->assertSame('2024-01-01', Post::getDate($record, '%Y-%m-%d'));
        $this->assertSame('11:00', Post::getTime($record, '%H:%M'));
        $this->assertSame('First Name', Post::getAuthorCN($record));
        $record->moveStart();
        $this->assertStringContainsString('https://example.test', Post::getAuthorLink($record));
        $this->assertSame('a%2eb%40example%2etest', Post::getAuthorEmail($record));
        $this->assertSame('a.b@example.test', Post::getAuthorEmail($record, false));
        $this->assertStringStartsWith('urn:md5:', Post::getFeedID($record));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT/', Post::getISO8601Date($record));
        $this->assertNotSame('', Post::getRFC822Date($record, 'creadt'));
    }

    public function testCommentHelpersAndTrackbackContent(): void
    {
        $record = MetaRecord::newFromArray([[
            'comment_dt'        => '2024-01-02 03:04:05',
            'comment_upddt'     => '2024-01-02 03:04:06',
            'comment_tz'        => 'UTC',
            'comment_site'      => ' https://example.test/ ',
            'comment_email'     => 'a.b@example.test',
            'comment_trackback' => 1,
            'comment_content'   => '<p><strong>A &amp; B</strong></p><p>Body</p>',
            'comment_id'        => 42,
        ]]);
        $record->extend(Comment::class);

        $this->assertSame(strtotime('2024-01-02 03:04:05'), Comment::getTS($record));
        $this->assertSame(strtotime('2024-01-02 03:04:06'), Comment::getTS($record, 'upddt'));
        $this->assertSame('https://example.test/', Comment::getAuthorURL($record));
        $this->assertSame('a%2eb%40example%2etest', Comment::getEmail($record));
        $this->assertSame('a.b@example.test', Comment::getEmail($record, false));
        $this->assertSame('2024-01-02', Comment::getDate($record, '%Y-%m-%d'));
        $this->assertSame('03:04', Comment::getTime($record, '%H:%M'));
        $this->assertSame('A & B', Comment::getTrackbackTitle($record));
        $this->assertSame('<p>Body</p>', Comment::getTrackbackContent($record));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT/', Comment::getISO8601Date($record));
        $this->assertNotSame('', Comment::getRFC822Date($record, 'upddt'));
        $this->assertFalse(Comment::isMe(MetaRecord::newFromArray([['user_id' => '']])));
        $this->assertSame('', Comment::getTrackbackContent(MetaRecord::newFromArray([['comment_trackback' => 0]])));
        $this->assertSame('', Comment::getTrackbackTitle(MetaRecord::newFromArray([['comment_trackback' => 0, 'comment_content' => '']])));
    }

    public function testUserOptionsHandleSerializedAndInvalidValues(): void
    {
        $valid   = MetaRecord::newFromArray([['user_options' => serialize(['theme' => 'dark'])]]);
        $invalid = MetaRecord::newFromArray([['user_options' => 'not serialized']]);

        // @phpstan-ignore staticMethod.deprecated
        $this->assertSame(['theme' => 'dark'], User::options($valid));
        $this->assertSame('dark', User::option($valid, 'theme'));
        $this->assertNull(User::option($valid, 'missing'));
        // @phpstan-ignore staticMethod.deprecated
        $this->assertSame([], User::options($invalid));
        // @phpstan-ignore staticMethod.deprecated
        $this->assertSame([], User::options(MetaRecord::newFromArray([['user_options' => '']])));
        $this->assertSame(AuthInterface::PERMISSION_SUPERADMIN, User::admin(MetaRecord::newFromArray([['user_super' => 1]])));
        $this->assertSame('', User::admin(MetaRecord::newFromArray([['user_super' => 0, 'user_id' => '']])));
    }

    public function testRecordStaticConversionAndCredentialData(): void
    {
        $record = MetaRecord::newFromArray([['user_options' => '', 'credential_data' => \Dotclear\App::credential()->encryptData(['data' => 'secret', 'key' => 'value'])]]);
        $this->assertSame(['data' => 'secret', 'key' => 'value'], Credential::getAllData($record));
        $this->assertSame('secret', Credential::getData($record));
        $this->assertNull(Credential::getData($record, 'missing'));
        $this->assertSame('First Name', Log::getUserCN(MetaRecord::newFromArray([['user_id' => 'id', 'user_name' => 'Name', 'user_firstname' => 'First', 'user_displayname' => '']])));
        $this->assertSame('id', Credential::getUserCN(MetaRecord::newFromArray([['user_id' => 'id', 'user_name' => null, 'user_firstname' => null, 'user_displayname' => null]])));

        $blogRecord = MetaRecord::newFromArray([['id' => 1]]);
        // @phpstan-ignore staticMethod.deprecated
        $this->assertSame($blogRecord, Blog::toExtStatic($blogRecord));
        $this->assertTrue($blogRecord->hasStatic());
        // @phpstan-ignore staticMethod.deprecated
        $this->assertSame($record, User::toExtStatic($record));
        $this->assertTrue($record->hasStatic());
    }
}
