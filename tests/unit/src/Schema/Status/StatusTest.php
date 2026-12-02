<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Status;

use Dotclear\Schema\Status\Blog as BlogStatus;
use Dotclear\Schema\Status\Comment as CommentStatus;
use Dotclear\Schema\Status\Post as PostStatus;
use Dotclear\Schema\Status\User as UserStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StatusTest extends TestCase
{
    /**
     * @return array<string, array{class-string<BlogStatus|CommentStatus|PostStatus|UserStatus>, string, array<int, string>, array<string, string>, array<string, string>, int}>
     */
    public static function statuses(): array
    {
        return [
            'blog' => [BlogStatus::class, 'blog_status', [1 => 'Online', 0 => 'Offline', -1 => 'Removed', -2 => 'Undefined'], ['Online' => '1', 'Offline' => '0', 'Removed' => '-1', 'Undefined' => '-2'], ['Online' => 'online', 'Offline' => 'offline', 'Removed' => 'removed'], 0],
            'comment' => [CommentStatus::class, 'comment_status', [1 => 'Published', 0 => 'Unpublished', -1 => 'Pending', -2 => 'Junk'], ['Published' => '1', 'Unpublished' => '0', 'Pending' => '-1', 'Junk' => '-2'], ['Published' => 'published', 'Unpublished' => 'unpublished', 'Pending' => 'pending', 'Junk' => 'junk'], 0],
            'post' => [PostStatus::class, 'post_status', [1 => 'Published', 0 => 'Unpublished', -1 => 'Scheduled', -2 => 'Pending'], ['Published' => '1', 'Unpublished' => '0', 'Scheduled' => '-1', 'Pending' => '-2'], ['Published' => 'published', 'Unpublished' => 'unpublished', 'Scheduled' => 'scheduled', 'Pending' => 'pending'], 0],
            'user' => [UserStatus::class, 'user_status', [1 => 'Enabled (1)', 0 => 'Disabled (1)'], ['Enabled (1)' => '1', 'Disabled (1)' => '0'], ['Enabled (1)' => 'enabled', 'Disabled (1)' => 'disabled'], 0],
        ];
    }

    /**
     * @param class-string<BlogStatus|CommentStatus|PostStatus|UserStatus> $class
     * @param array<int, string>                                           $levels
     * @param array<string, string>                                        $combo
     * @param array<string, string>                                        $actions
     */
    #[DataProvider('statuses')]
    public function testStatusDefinitions(string $class, string $column, array $levels, array $combo, array $actions, int $threshold): void
    {
        $statuses = new $class();

        $this->assertSame($column, $statuses->column());
        $this->assertSame($levels, $statuses->statuses());
        $this->assertSame($combo, $statuses->combo());
        $this->assertSame($actions, $statuses->action());
        $this->assertSame($threshold, $statuses->threshold());
        $this->assertCount(count($levels), $statuses->dump());
    }
}
