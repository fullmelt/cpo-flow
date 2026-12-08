<?php

namespace App\Integracoes;

use App\Models\Integracao;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;

/**
 * Um sistema de terceiros de onde vem o valor de uma despesa recorrente.
 * Para acrescentar um, implemente esta interface e registre em Conectores::LISTA.
 */
interface Conector
{
    /** Identificador gravado no banco (ex.: "cloudtalk"). Não mude depois de usar. */
    public function chave(): string;

    public function nome(): string;

    /** Uma frase, na tela de integrações, explicando de onde vem o valor. */
    public function descricao(): string;

    /** @return list<string> */
    public function credenciaisObrigatorias(): array;

    /**
     * Campos das credenciais. Ficam criptografados e nunca são mostrados de volta.
     *
     * @return list<Component|Field>
     */
    public function camposDeCredenciais(): array;

    /**
     * Campos da configuração (valores fixos, moeda...), guardados em "configuracao".
     *
     * @return list<Component|Field>
     */
    public function camposDeConfiguracao(): array;

    /**
     * Configuração com que a integração nasce, antes de alguém salvar a tela.
     *
     * @return array<string, mixed>
     */
    public function configuracaoPadrao(): array;

    /**
     * Faz uma chamada simples e devolve uma mensagem para a tela.
     *
     * @throws FalhaNaIntegracao
     */
    public function testarConexao(Integracao $integracao): string;

    /**
     * Quanto a despesa da competência custou, na moeda da integração.
     *
     * @throws FalhaNaIntegracao
     */
    public function apurar(Integracao $integracao, CarbonImmutable $competencia): Apuracao;
}
