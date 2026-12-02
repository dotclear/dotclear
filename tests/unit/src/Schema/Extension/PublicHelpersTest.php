<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Extension;

use Dotclear\Database\MetaRecord;
use Dotclear\Schema\Extension\Comment;
use Dotclear\Schema\Extension\CommentPublic;
use Dotclear\Schema\Extension\Post;
use Dotclear\Schema\Extension\PostPublic;
use PHPUnit\Framework\TestCase;

class PublicHelpersTest extends TestCase
{
    public function testPostPublicContentAndExcerptWithoutSmilies(): void
    {
        $record = MetaRecord::newFromArray([[
            'post_type'          => 'post',
            'post_url'           => 'hello',
            'post_content_xhtml' => '<p>Content</p>',
            'post_excerpt_xhtml' => '<p>Excerpt</p>',
        ]]);
        $record->extend(PostPublic::class);
        $record->extend(Post::class);

        $this->assertSame('<p>Content</p>', PostPublic::getContent($record));
        $this->assertSame('<p>Excerpt</p>', PostPublic::getExcerpt($record));
    }

    public function testCommentPublicContentAndAuthorHelpers(): void
    {
        $record = MetaRecord::newFromArray([[
            'post_type'        => 'post',
            'post_url'         => 'hello',
            'comment_content'  => '<a href="/relative">Comment link</a>',
            'comment_author'   => 'A & B',
            'comment_site'     => 'https://author.test',
            'comment_trackback' => 0,
        ]]);
        $record->extend(CommentPublic::class);
        $record->extend(Comment::class);

        $this->assertStringContainsString('rel="ugc', CommentPublic::getContent($record));
        $this->assertStringContainsString('https://author.test', Comment::getAuthorLink($record));
        $withoutSite = MetaRecord::newFromArray([['comment_author' => 'A & B', 'comment_site' => '']]);
        $withoutSite->extend(Comment::class);
        $this->assertSame('A &amp; B', Comment::getAuthorLink($withoutSite));
    }
}
