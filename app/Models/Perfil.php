<?php

namespace App\Models;

use App\Exceptions\OperacaoInvalida;
use App\Support\Perfis;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Models\Role;

/**
 * Perfil de acesso (o "role" do spatie/laravel-permission), editável na tela
 * Administração › Perfis e permissões.
 *
 * O Administrador não se edita: tem sempre todas as permissões. Os perfis que
 * vêm do código (App\Support\Perfis) não se excluem; os criados na tela, sim,
 * quando ninguém mais os usa.
 *
 * @property string $name
 * @property ?string $descricao
 */
class Perfil extends Role
{
    use LogsActivity;

    /**
     * Lista explícita: o pacote só protege a chave e o Laravel guardaria em cache
     * as colunas de antes da descrição existir (a migration que a criou sincroniza na mesma execução).
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'guard_name', 'descricao'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('perfis')
            ->logOnly(['name', 'descricao'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function ehAdministrador(): bool
    {
        return $this->name === Perfis::ADMINISTRADOR;
    }

    /**
     * Perfil que vem do código: o deploy o recria se faltar, então não se exclui.
     */
    public function ehPadrao(): bool
    {
        return array_key_exists($this->name, Perfis::mapa());
    }

    public function rotulo(): string
    {
        return filled($this->descricao) ? "{$this->name}: {$this->descricao}" : $this->name;
    }

    /**
     * @return list<string>
     */
    public function nomesDasPermissoes(): array
    {
        return $this->permissions->pluck('name')->sort()->values()->all();
    }

    /**
     * Troca as permissões do perfil. A troca vai para a trilha de ações com a
     * lista anterior e a nova, porque o pacote de permissões não a registra.
     *
     * @param  list<string>  $permissoes
     */
    public function definirPermissoes(array $permissoes): void
    {
        if ($this->ehAdministrador()) {
            throw new OperacaoInvalida('O perfil Administrador tem sempre todas as permissões e não pode ser alterado.');
        }

        $desconhecidas = array_diff($permissoes, array_keys(Perfis::PERMISSOES));

        if ($desconhecidas !== []) {
            throw new OperacaoInvalida('Permissão desconhecida: '.implode(', ', $desconhecidas).'.');
        }

        $anteriores = $this->nomesDasPermissoes();
        $novas = array_values(array_unique($permissoes));
        sort($novas);

        if ($anteriores === $novas) {
            return;
        }

        $this->syncPermissions($novas);
        $this->unsetRelation('permissions');

        activity('perfis')
            ->performedOn($this)
            ->event('permissoes_alteradas')
            ->withProperties([
                'old' => ['permissoes' => Perfis::rotulos($anteriores)],
                'attributes' => ['permissoes' => Perfis::rotulos($novas)],
            ])
            ->log('permissoes_alteradas');
    }

    public function podeSerExcluido(): bool
    {
        return ! $this->ehPadrao() && ! $this->users()->exists();
    }
}
