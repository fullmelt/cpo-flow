<?php

namespace App\Models;

use App\Enums\EventoAcesso;
use App\Exceptions\AuditoriaImutavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/**
 * Registro da trilha de acesso. Só pode ser criado: editar ou apagar lança
 * AuditoriaImutavel, e nenhuma tela oferece essas ações.
 */
class AuditoriaAcesso extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'auditoria_acessos';

    protected $fillable = [
        'user_id',
        'email_tentado',
        'evento',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'evento' => EventoAcesso::class,
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new AuditoriaImutavel);
        static::deleting(fn () => throw new AuditoriaImutavel);
    }

    public static function registrar(
        EventoAcesso $evento,
        ?User $usuario = null,
        ?string $emailTentado = null,
        ?Request $request = null,
    ): self {
        $request ??= request();

        return static::create([
            'user_id' => $usuario?->getKey(),
            'email_tentado' => $usuario ? null : $emailTentado,
            'evento' => $evento,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 1000) : null,
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
