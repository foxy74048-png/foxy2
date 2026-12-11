<?php

namespace App\Commerce\Channels;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable as QueueableJob;

/**
 * Traz os anúncios que a conta já tem no canal (pode levar minutos com milhares de anúncios). Um por conta.
 */
class ImportChannelListings implements ShouldBeUnique, ShouldQueue
{
    use QueueableJob;

    public int $tries = 1;

    public int $timeout = 1800;

    public int $uniqueFor = 1800;

    public function __construct(public string $organizationId, public string $connectionId, public string $stockSource) {}

    public function uniqueId(): string
    {
        return $this->connectionId;
    }

    public function handle(ChannelSync $sync, ListingImporter $importer): void
    {
        $sync->as($this->organizationId, 'canal', function () use ($importer) {
            $connection = ChannelConnection::find($this->connectionId);
            if (! $connection || ! $connection->isActive()) {
                return;
            }

            try {
                $importer->run($connection, $this->stockSource);
            } catch (ChannelError $e) {
                $connection->update(['settings' => array_merge($connection->settings ?? [], ['listing_import' => ['error' => $e->getMessage(), 'at' => now()->toIso8601String()]])]);
            }
        });
    }
}
