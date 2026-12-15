<?php

namespace App\Http\Controllers\Dados;

use App\Enums\EventoAcesso;
use App\Http\Controllers\Controller;
use App\Models\AuditoriaAcesso;
use App\Models\Despesa;
use App\Models\User;
use App\Support\DescricaoAtividade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

/**
 * As duas trilhas de auditoria, só leitura: ações (activity_log, com antes e
 * depois de cada campo) e acessos (logins, falhas, saídas e bloqueios). Os
 * filtros vêm no endereço; 50 registros por página, do mais novo ao mais antigo.
 */
class AuditoriaController extends Controller
{
    public const POR_PAGINA = 50;

    public function acoes(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Activity::class);

        $evento = $this->texto($request, 'evento', array_keys(DescricaoAtividade::EVENTOS));
        $tipo = $this->texto($request, 'tipo', array_keys(DescricaoAtividade::TIPOS));
        $quem = (string) $request->query('quem', '');

        $consulta = Activity::query()
            ->when($evento, fn (Builder $q) => $q->where('event', $evento))
            ->when($tipo, fn (Builder $q) => $q->where('subject_type', $tipo))
            ->when($quem === 'sistema', fn (Builder $q) => $q->whereNull('causer_id'))
            ->when(ctype_digit($quem), fn (Builder $q) => $q->where('causer_type', (new User)->getMorphClass())->where('causer_id', (int) $quem));
        $this->periodo($consulta, $request);

        [$pagina, $paginas, $quantidade] = $this->paginacao($consulta, $request);

        $atividades = $consulta->with('causer')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)->get();
        // Link para a página da despesa, quando ela ainda existe.
        $despesas = Despesa::query()
            ->whereKey($atividades->where('subject_type', Despesa::class)->pluck('subject_id')->unique()->all())
            ->pluck('id')
            ->flip();
        $nomes = DescricaoAtividade::nomesCitados($atividades);

        $itens = $atividades
            ->map(function (Activity $atividade) use ($despesas, $nomes): array {
                $alteracoes = DescricaoAtividade::alteracoes($atividade, $nomes);

                return [
                    'id' => $atividade->id,
                    'quando' => $atividade->created_at?->format('d/m/Y H:i:s'),
                    'quem' => $atividade->causer?->name,
                    'evento' => $atividade->event,
                    'eventoRotulo' => DescricaoAtividade::evento($atividade->event),
                    // Exportação não tem registro de origem: mostra o que foi exportado.
                    'registro' => $atividade->subject_type
                        ? DescricaoAtividade::tipo($atividade->subject_type).' #'.$atividade->subject_id
                        : (string) $atividade->description,
                    'link' => $atividade->subject_type === Despesa::class && $despesas->has($atividade->subject_id)
                        ? route('despesas.detalhe', $atividade->subject_id)
                        : null,
                    'campos' => implode(', ', array_column($alteracoes, 'campo')),
                    'alteracoes' => $alteracoes,
                ];
            });

        return response()->json([
            'filtros' => array_filter([
                'evento' => $evento,
                'tipo' => $tipo,
                'quem' => $quem !== '' ? $quem : null,
                'de' => $this->data($request, 'de'),
                'ate' => $this->data($request, 'ate'),
            ]),
            'itens' => $itens,
            'quantidade' => $quantidade,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'opcoes' => $request->boolean('opcoes') ? [
                'eventos' => $this->lista(DescricaoAtividade::EVENTOS),
                'tipos' => $this->lista(DescricaoAtividade::TIPOS),
                'usuarios' => [
                    ['id' => 'sistema', 'nome' => 'Sistema (ações automáticas)'],
                    ...User::query()->orderBy('name')->get(['id', 'name'])
                        ->map(fn (User $u): array => ['id' => (string) $u->id, 'nome' => $u->name])->all(),
                ],
            ] : null,
        ]);
    }

    public function acessos(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AuditoriaAcesso::class);

        $evento = $this->texto($request, 'evento', array_column(EventoAcesso::cases(), 'value'));
        $usuario = ctype_digit((string) $request->query('usuario')) ? (int) $request->query('usuario') : null;
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 100);

        $consulta = AuditoriaAcesso::query()
            ->when($evento, fn (Builder $q) => $q->where('evento', $evento))
            ->when($usuario, fn (Builder $q) => $q->where('user_id', $usuario))
            ->when($busca !== '', function (Builder $q) use ($busca) {
                $termo = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($busca)).'%';
                $q->where(fn (Builder $q) => $q
                    ->whereRaw("lower(email_tentado) like ? escape '!'", [$termo])
                    ->orWhereRaw("ip like ? escape '!'", [$termo]));
            });
        $this->periodo($consulta, $request);

        [$pagina, $paginas, $quantidade] = $this->paginacao($consulta, $request);

        $itens = $consulta->with('usuario')->orderByDesc('created_at')->orderByDesc('id')
            ->forPage($pagina, self::POR_PAGINA)->get()
            ->map(fn (AuditoriaAcesso $acesso): array => [
                'id' => $acesso->id,
                'quando' => $acesso->created_at?->format('d/m/Y H:i:s'),
                'evento' => $acesso->evento->value,
                'eventoRotulo' => $acesso->evento->rotulo(),
                'tom' => $acesso->evento->cor(),
                'usuario' => $acesso->usuario?->name,
                'emailTentado' => $acesso->email_tentado,
                'ip' => $acesso->ip,
                'navegador' => $acesso->user_agent,
            ]);

        return response()->json([
            'filtros' => array_filter([
                'evento' => $evento,
                'usuario' => $usuario,
                'busca' => $busca !== '' ? $busca : null,
                'de' => $this->data($request, 'de'),
                'ate' => $this->data($request, 'ate'),
            ]),
            'itens' => $itens,
            'quantidade' => $quantidade,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'opcoes' => $request->boolean('opcoes') ? [
                'eventos' => $this->lista(EventoAcesso::opcoes()),
                'usuarios' => User::query()->orderBy('name')->get(['id', 'name'])
                    ->map(fn (User $u): array => ['id' => $u->id, 'nome' => $u->name])->all(),
            ] : null,
        ]);
    }

    /**
     * @param  list<string>  $validos
     */
    private function texto(Request $request, string $campo, array $validos): ?string
    {
        $valor = $request->query($campo);

        return is_string($valor) && in_array($valor, $validos, true) ? $valor : null;
    }

    private function data(Request $request, string $campo): ?string
    {
        $valor = $request->query($campo);

        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        return checkdate((int) substr($valor, 5, 2), (int) substr($valor, 8, 2), (int) substr($valor, 0, 4)) ? $valor : null;
    }

    private function periodo(Builder $consulta, Request $request): void
    {
        if ($de = $this->data($request, 'de')) {
            $consulta->where('created_at', '>=', Carbon::parse($de)->startOfDay());
        }

        if ($ate = $this->data($request, 'ate')) {
            $consulta->where('created_at', '<=', Carbon::parse($ate)->endOfDay());
        }
    }

    /**
     * @return array{int, int, int}
     */
    private function paginacao(Builder $consulta, Request $request): array
    {
        $quantidade = (clone $consulta)->count();
        $paginas = max(1, (int) ceil($quantidade / self::POR_PAGINA));
        $pagina = min($paginas, max(1, (int) $request->query('pagina', 1)));

        return [$pagina, $paginas, $quantidade];
    }

    /**
     * @param  array<string, string>  $opcoes
     * @return list<array{id: string, nome: string}>
     */
    private function lista(array $opcoes): array
    {
        return collect($opcoes)->map(fn (string $nome, string $id): array => ['id' => $id, 'nome' => $nome])->values()->all();
    }
}
