<?php

namespace App\Integracoes;

use App\Models\Integracao;
use Carbon\CarbonImmutable;

/**
 * Uma integração de onde vem o valor de uma despesa recorrente (ex.: CloudTalk).
 * Para acrescentar uma, implemente esta interface e registre em Conectores::LISTA.
 */
interface Conector extends Integravel
{
    /**
     * Quanto a despesa da competência custou, na moeda da integração.
     *
     * @throws FalhaNaIntegracao
     */
    public function apurar(Integracao $integracao, CarbonImmutable $competencia): Apuracao;
}
