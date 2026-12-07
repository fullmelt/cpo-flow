<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Trilha de ações padrão do CPO Flow: só os campos listados em
 * $camposAuditados, só o que mudou, e nada quando nada mudou.
 *
 * @property-read list<string> $camposAuditados
 */
trait RegistraAtividade
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName($this->getTable())
            ->logOnly($this->camposAuditados)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
