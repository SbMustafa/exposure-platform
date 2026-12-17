<?php

namespace App\Console\Commands;

use App\Jobs\ProcessBrokerResult;
use App\Jobs\ProcessScannerResult;
use App\Services\Domain\FreeDomainTeaser;
use App\Services\Domain\ScannerQueue;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/** Long-running: reads results from the scanner's Redis and hands them to the platform. */
class CollectScannerResults extends Command
{
    protected $signature = 'scanner:collect {--once : Process at most one result, then exit}';

    protected $description = 'Collect results from the isolated scanner worker';

    private bool $running = true;

    public function handle(ScannerQueue $queue, FreeDomainTeaser $teasers): int
    {
        if (extension_loaded('pcntl')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $this->running = false);
            pcntl_signal(SIGINT, fn () => $this->running = false);
        }

        $this->info('Collecting scanner results…');

        while ($this->running) {
            try {
                $result = $queue->pop(5);
            } catch (Throwable $e) {
                $this->error('Scanner Redis unavailable: '.class_basename($e));
                sleep(5);

                continue;
            }

            if ($result !== null) {
                $this->route($result, $teasers);
            }

            if ($this->option('once')) {
                break;
            }
        }

        return self::SUCCESS;
    }

    private function route(array $result, FreeDomainTeaser $teasers): void
    {
        $id = (string) ($result['id'] ?? '');

        if (str_starts_with($id, 'free:')) {
            $teasers->complete(substr($id, 5), $result);
        } elseif (str_starts_with($id, 'broker:')) {
            ProcessBrokerResult::dispatch(substr($id, 7), $result);
        } elseif (Str::isUlid($id)) {
            ProcessScannerResult::dispatch($id, $result);
        }
    }
}
