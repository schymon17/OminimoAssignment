<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('posts:archive-old {--days=365 : Archive posts older than this many days}')]
#[Description('Archive posts that have not been updated for a long time')]
class ArchiveOldPosts extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));

        $updated = Post::query()
            ->whereNull('archived_at')
            ->where('created_at', '<', now()->subDays($days))
            ->update(['archived_at' => now()]);

        $this->info("Archived {$updated} old posts.");

        return self::SUCCESS;
    }
}
