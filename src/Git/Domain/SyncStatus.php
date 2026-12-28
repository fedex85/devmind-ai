<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Estado de la última sincronización de un repositorio. Los valores se guardan en MongoDB: no deben cambiar.
 */
enum SyncStatus: string
{
    case Pending = 'pending';
    case Synced = 'synced';
    case Failed = 'failed';
}
