<?php

namespace App\Integracoes;

use App\Models\Integracao;

/**
 * Um sistema de terceiros configurável na tela de integrações: tem credenciais,
 * configuração e um teste de conexão. Registre em Conectores::LISTA.
 *
 * Quem também informa o valor de uma despesa recorrente implementa Conector.
 */
interface Integravel
{
    /** Identificador gravado no banco (ex.: "cloudtalk"). Não mude depois de usar. */
    public function chave(): string;

    public function nome(): string;

    /** Uma frase, na tela de integrações, explicando para que serve. */
    public function descricao(): string;

    /** O que acontece quando a integração está ativa (texto abaixo do botão "Ativa"). */
    public function textoAtiva(): string;

    /** @return list<string> */
    public function credenciaisObrigatorias(): array;

    /**
     * Campos das credenciais. Ficam criptografados e nunca são mostrados de volta.
     *
     * @return list<CampoDeIntegracao>
     */
    public function camposDeCredenciais(): array;

    /**
     * Campos da configuração (valores fixos, moeda...), guardados em "configuracao".
     * Recebe a integração para a ajuda poder depender do que já foi salvo.
     *
     * @return list<CampoDeIntegracao>
     */
    public function camposDeConfiguracao(Integracao $integracao): array;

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
}
