<?php

namespace App\Console\Commands;

use App\Services\NoticeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DeliverNotices extends Command
{
    protected $signature = 'simobi:notices';

    protected $description = 'Prepare flight reminders and deliver committed travel notices';

    public function handle(NoticeService $notices): void
    {
        Cache::lock('simobi:dispatch', 1800)->get(function () use ($notices): void {
            $notices->digest();
            $notices->deliver();
        });
    }
}
