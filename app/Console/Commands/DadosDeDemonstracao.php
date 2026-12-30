<?php

namespace App\Console\Commands;

use App\Aprovacao\Lembretes;
use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\TipoContaPagamento;
use App\Enums\TipoValorRecorrencia;
use App\Exceptions\OperacaoInvalida;
use App\Faturas\LeituraDeFatura;
use App\Integracoes\ImportadorDeValor;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Fornecedor;
use App\Models\Integracao;
use App\Models\Recorrencia;
use App\Models\User;
use App\Support\Arquivos;
use App\Support\Documento;
use App\Support\Perfis;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

/**
 * Dados fictícios para as capturas de tela do manual (scripts/manual/capturar.mjs).
 *
 * Só roda em ambiente local com SQLite: nunca encosta no banco de produção.
 * Os nomes e CNPJs são inventados (os CNPJs têm dígitos válidos, mas não são de ninguém conhecido).
 */
#[Signature('cpo:demonstracao')]
#[Description('Preenche um banco local vazio com dados fictícios para o manual')]
class DadosDeDemonstracao extends Command
{
    /** Senha e segredo do 2FA dos usuários de demonstração. Só existem no banco local do manual. */
    public const SENHA = 'Demonstracao2026!';

    public const SEGREDO_2FA = 'JBSWY3DPEHPK3PXP';

    public function handle(): int
    {
        if (! app()->environment('local') || config('database.default') !== 'sqlite') {
            $this->components->error('Só roda em ambiente local com SQLite.');

            return self::FAILURE;
        }

        if (Despesa::query()->exists()) {
            $this->components->error('O banco já tem despesas. Use um banco novo (migrate:fresh).');

            return self::FAILURE;
        }

        mt_srand(2026);
        Perfis::sincronizar();

        $administrador = $this->usuario('Ana Souza', 'ana@unicpo.test', Perfis::ADMINISTRADOR);
        $financeiro = $this->usuario('Bruno Lima', 'bruno@unicpo.test', Perfis::FINANCEIRO);
        $administrador->update(['aviso_vencimento_dias' => 3]);
        $this->usuario('Carla Dias', 'carla@unicpo.test', Perfis::CONSULTA);
        $this->usuario('Diego Alves', 'diego@unicpo.test', Perfis::FINANCEIRO, comDoisFatores: false);
        $this->usuario('Elisa Rocha', 'elisa@unicpo.test', Perfis::CONSULTA)->update(['ativo' => false]);
        $aprovador = $this->usuario('Fernanda Melo', 'fernanda@unicpo.test', Perfis::APROVADOR);

        Auth::login($administrador);

        $categorias = $this->categorias();
        $centros = collect(['ADM' => 'Administrativo', 'COM' => 'Comercial', 'OPE' => 'Operação', 'TEC' => 'Tecnologia'])
            ->map(fn (string $nome, string $codigo) => CentroCusto::create(['codigo' => $codigo, 'nome' => $nome]));
        $contas = [
            ContaPagamento::create(['nome' => 'Conta corrente principal', 'tipo' => TipoContaPagamento::ContaBancaria]),
            ContaPagamento::create(['nome' => 'Cartão corporativo', 'tipo' => TipoContaPagamento::CartaoCredito]),
        ];
        $fornecedores = $this->fornecedores();

        $modelos = [
            // descrição, fornecedor, categoria, centro, valor médio (centavos), dia de vencimento
            ['Aluguel da sede', 'imobiliaria', 'Aluguel', 'ADM', 1_850_000, 5],
            ['Linhas móveis', 'telecom', 'Telefonia › Linhas móveis', 'COM', 412_000, 15],
            ['Internet da sede', 'telecom', 'Telefonia › Internet', 'ADM', 89_900, 10],
            ['Licenças do CRM', 'software', 'Software', 'COM', 640_000, 20],
            ['Hospedagem e servidores', 'nuvem', 'Software', 'TEC', 520_000, 8],
            ['Energia elétrica', 'energia', 'Utilidades', 'ADM', 210_000, 18],
            ['Campanhas digitais', 'agencia', 'Marketing', 'COM', 900_000, 25],
            ['Contabilidade', 'contabil', 'Serviços', 'ADM', 350_000, 10],
        ];

        $hoje = CarbonImmutable::today();

        foreach ($modelos as [$descricao, $fornecedor, $categoria, $centro, $media, $dia]) {
            for ($meses = 11; $meses >= 0; $meses--) {
                $competencia = $hoje->startOfMonth()->subMonths($meses);
                $vencimento = $competencia->day(min($dia, $competencia->daysInMonth));
                $despesa = Despesa::create([
                    'descricao' => "{$descricao} (".$competencia->format('m/Y').')',
                    'fornecedor_id' => $fornecedores[$fornecedor]->id,
                    'categoria_id' => $categorias[$categoria]->id,
                    'centro_custo_id' => $centros[$centro]->id,
                    'valor_centavos' => (int) round($media * (0.85 + mt_rand(0, 30) / 100) / 100) * 100,
                    'vencimento' => $vencimento,
                    'competencia' => $competencia,
                ]);

                if ($vencimento->lt($hoje->subDays(2)) && ! ($meses === 0 && $descricao === 'Energia elétrica')) {
                    // Algumas contas de consumo pagas com atraso, com multa de 2% e juros: o painel mostra o acréscimo.
                    $atrasada = in_array($descricao, ['Energia elétrica', 'Internet da sede'], true) && in_array($meses, [2, 5, 9], true);
                    $this->pagar($despesa, $contas[mt_rand(0, 1)], $atrasada ? $vencimento->addDays(4) : $vencimento,
                        $atrasada ? (int) round($despesa->valor_centavos * 1.0213) : null);
                }
            }
        }

        // Situações que o manual mostra: cancelada, atrasada e um pagamento estornado.
        $cancelada = Despesa::create([
            'descricao' => 'Evento de lançamento',
            'fornecedor_id' => $fornecedores['agencia']->id,
            'categoria_id' => $categorias['Marketing']->id,
            'centro_custo_id' => $centros['COM']->id,
            'valor_centavos' => 1_200_000,
            'vencimento' => $hoje->addDays(12),
        ]);
        $cancelada->cancelar('Evento adiado para o ano que vem.');

        Despesa::create([
            'descricao' => 'Seguro do escritório',
            'fornecedor_id' => $fornecedores['manutencao']->id,
            'categoria_id' => $categorias['Serviços']->id,
            'centro_custo_id' => $centros['ADM']->id,
            'valor_centavos' => 96_500,
            'vencimento' => $hoje->subDays(4),
        ]);

        $estornada = Despesa::create([
            'descricao' => 'Manutenção do ar-condicionado',
            'fornecedor_id' => $fornecedores['manutencao']->id,
            'categoria_id' => $categorias['Serviços']->id,
            'centro_custo_id' => $centros['ADM']->id,
            'valor_centavos' => 78_000,
            'vencimento' => $hoje->addDays(3),
        ]);
        $this->pagar($estornada, $contas[0], $hoje->subDay());
        $estornada->estornarPagamento('Pagamento lançado na despesa errada.');

        $this->recorrencias($fornecedores, $categorias, $centros);
        $this->importacoesCloudTalk($hoje);

        // Conta variável do mês passado esperando a fatura: a fatura da Nuvem Telecom é lançada sozinha nela.
        Despesa::create([
            'descricao' => 'Linhas móveis da operação ('.$hoje->subMonth()->format('m/Y').')',
            'fornecedor_id' => $fornecedores['telecom']->id,
            'categoria_id' => $categorias['Telefonia › Linhas móveis']->id,
            'centro_custo_id' => $centros['OPE']->id,
            'vencimento' => $hoje->addDays(9),
            'competencia' => $hoje->subMonth()->startOfMonth(),
        ]);
        $this->faturas($hoje);
        $this->aprovacoes($hoje, $financeiro, $aprovador, $fornecedores, $categorias, $centros);

        Auth::logout();

        $this->components->info('Dados de demonstração criados. Acesso: ana@unicpo.test / '.self::SENHA);

        return self::SUCCESS;
    }

    /**
     * Liga a aprovação a partir de R$ 5.000,00 e deixa uma despesa de cada jeito:
     * esperando (duas que parecem repetidas, uma com valor acima do anterior e uma sem
     * alerta), aprovada e recusada. Lançadas pelo Financeiro, decididas pela Aprovadora.
     *
     * @param  array<string, Fornecedor>  $fornecedores
     * @param  array<string, Categoria>  $categorias
     * @param  Collection<string, CentroCusto>  $centros
     */
    private function aprovacoes(CarbonImmutable $hoje, User $financeiro, User $aprovador, array $fornecedores, array $categorias, Collection $centros): void
    {
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 500_000))->salvar();
        (new Lembretes(lembrarDepoisDeHoras: 24, avisarAdministradoresDepoisDeHoras: 48, aprovarPeloEmail: true, tetoDoEmailCentavos: 1_000_000))->salvar();

        Auth::login($financeiro);

        $lancar = fn (string $descricao, string $fornecedor, string $categoria, string $centro, int $valor, int $dias) => Despesa::create([
            'descricao' => $descricao,
            'fornecedor_id' => $fornecedores[$fornecedor]->id,
            'categoria_id' => $categorias[$categoria]->id,
            'centro_custo_id' => $centros[$centro]->id,
            'valor_centavos' => $valor,
            'vencimento' => $hoje->addDays($dias),
        ]);

        $notebooks = $lancar('Notebooks para a equipe comercial', 'software', 'Software', 'COM', 1_890_000, 10);
        // Lançada duas vezes por engano: as duas aparecem com o alerta de repetida.
        $repetida = $lancar('Notebooks comerciais', 'software', 'Software', 'COM', 1_890_000, 12);
        // Uma sem alerta e uma 12% acima da anterior do fornecedor, para a fila de aprovações.
        $lancar('Brindes para clientes', 'agencia', 'Marketing', 'COM', 680_000, 9);
        $lancar('Servidor de cópia de segurança', 'nuvem', 'Software', 'TEC', 540_000, 15);
        $aprovada = $lancar('Treinamento da equipe de vendas', 'agencia', 'Serviços', 'COM', 620_000, 6);
        $recusada = $lancar('Consultoria de segurança da informação', 'nuvem', 'Serviços', 'TEC', 750_000, 14);

        // Esperas para o painel (tempo até aprovar, paradas) e para os lembretes.
        foreach ([[$notebooks, 30], [$repetida, 28], [$aprovada, 26]] as [$despesa, $horas]) {
            $despesa->forceFill(['aprovacao_pedida_em' => now()->subHours($horas)])->saveQuietly();
        }

        Auth::login($aprovador);
        $aprovada->refresh()->aprovar();
        $recusada->recusar('Falta a proposta assinada. Anexe a proposta e salve de novo.');
    }

    private function usuario(string $nome, string $email, string $perfil, bool $comDoisFatores = true): User
    {
        $usuario = User::create(['name' => $nome, 'email' => $email, 'password' => self::SENHA, 'ativo' => true]);
        $usuario->forceFill(['app_authentication_secret' => $comDoisFatores ? self::SEGREDO_2FA : null])->save();
        $usuario->syncRoles([$perfil]);

        return $usuario;
    }

    /**
     * @return array<string, Categoria>
     */
    private function categorias(): array
    {
        $categorias = [];

        foreach (['Aluguel', 'Telefonia', 'Software', 'Utilidades', 'Marketing', 'Serviços', 'Viagens'] as $nome) {
            $categorias[$nome] = Categoria::create(['nome' => $nome]);
        }

        foreach (['Linhas móveis', 'Internet'] as $nome) {
            $categorias["Telefonia › {$nome}"] = Categoria::create(['nome' => $nome, 'categoria_pai_id' => $categorias['Telefonia']->id]);
        }

        return $categorias;
    }

    /**
     * @return array<string, Fornecedor>
     */
    private function fornecedores(): array
    {
        $dados = [
            'imobiliaria' => ['Imobiliária Horizonte Ltda', 'financeiro@horizonte.exemplo'],
            'telecom' => ['Nuvem Telecom S.A.', 'faturas@nuvemtelecom.exemplo'],
            'software' => ['Atlas Sistemas Ltda', 'cobranca@atlas.exemplo'],
            'nuvem' => ['Data Cloud Serviços Ltda', null],
            'energia' => ['Companhia de Energia Exemplo', null],
            'agencia' => ['Agência Pulsar Comunicação', 'contato@pulsar.exemplo'],
            'contabil' => ['Contabilidade Prisma', null],
            'manutencao' => ['Clima Frio Manutenção ME', null],
        ];

        $fornecedores = [];
        $base = 10_000_000;

        foreach ($dados as $chave => [$nome, $email]) {
            $fornecedores[$chave] = Fornecedor::create([
                'nome' => $nome,
                'documento' => Documento::formatar(self::cnpj((string) $base++)),
                'email' => $email,
            ]);
        }

        return $fornecedores;
    }

    private function pagar(Despesa $despesa, ContaPagamento $conta, CarbonImmutable $data, ?int $valor = null): void
    {
        $caminho = 'comprovantes/demonstracao/'.$despesa->id.'.pdf';
        Arquivos::disco()->put($caminho, self::pdf('Comprovante de pagamento - demonstração'));

        $despesa->registrarPagamento([
            'pago_em' => $data,
            'valor_centavos' => $valor ?? $despesa->valor_centavos,
            'conta_pagamento_id' => $conta->id,
            'comprovante' => $caminho,
            'nome_comprovante' => 'comprovante.pdf',
        ]);
    }

    /**
     * @param  array<string, Fornecedor>  $fornecedores
     * @param  array<string, Categoria>  $categorias
     * @param  Collection<string, CentroCusto>  $centros
     */
    private function recorrencias(array $fornecedores, array $categorias, $centros): void
    {
        $inicio = CarbonImmutable::today()->startOfMonth()->addMonth();

        Recorrencia::create([
            'descricao' => 'Aluguel do depósito',
            'fornecedor_id' => $fornecedores['imobiliaria']->id,
            'categoria_id' => $categorias['Aluguel']->id,
            'centro_custo_id' => $centros['OPE']->id,
            'tipo_valor' => TipoValorRecorrencia::Fixo,
            'valor_centavos' => 420_000,
            'dia_vencimento' => 5,
            'meses_apos_competencia' => 0,
            'inicio' => $inicio,
            'ativa' => true,
        ]);

        Recorrencia::create([
            'descricao' => 'Linhas móveis da operação',
            'fornecedor_id' => $fornecedores['telecom']->id,
            'categoria_id' => $categorias['Telefonia › Linhas móveis']->id,
            'centro_custo_id' => $centros['OPE']->id,
            'tipo_valor' => TipoValorRecorrencia::Variavel,
            'dia_vencimento' => 15,
            'meses_apos_competencia' => 1,
            'inicio' => $inicio,
            'ativa' => true,
        ]);

        Recorrencia::create([
            'descricao' => 'CloudTalk',
            'fornecedor_id' => $fornecedores['software']->id,
            'categoria_id' => $categorias['Telefonia']->id,
            'centro_custo_id' => $centros['COM']->id,
            'tipo_valor' => TipoValorRecorrencia::Integracao,
            'integracao' => 'cloudtalk',
            'dia_vencimento' => 10,
            'meses_apos_competencia' => 1,
            'inicio' => $inicio->subMonths(3),
            'ativa' => true,
        ]);

        // Como ao salvar na tela: cada recorrência gera as despesas até o mês seguinte.
        Recorrencia::query()->each(fn (Recorrencia $recorrencia) => $recorrencia->gerarDespesas());
    }

    /**
     * CloudTalk com credenciais fictícias e duas importações: uma que deu certo e uma recusada, para a aba
     * Importações da despesa. As respostas do CloudTalk e do Banco Central são simuladas: nada sai da máquina.
     */
    private function importacoesCloudTalk(CarbonImmutable $hoje): void
    {
        $integracao = Integracao::para('cloudtalk');
        $integracao->atualizarCredenciais(['api_key_id' => 'demonstracao', 'api_key_secret' => 'demonstracao']);
        $integracao->fill([
            'ativa' => true,
            'configuracao' => ['moeda' => 'USD', 'licencas_centavos' => 15_000, 'acrescimo_percentual' => '4.38'],
        ])->save();

        $despesas = Recorrencia::where('integracao', 'cloudtalk')->sole()
            ->despesas()->with('recorrencia')->where('competencia', '<', $hoje->startOfMonth())->orderBy('competencia')->get();
        $ultimoDiaUtil = $despesas->first()->competencia->toImmutable()->endOfMonth();
        while ($ultimoDiaUtil->isWeekend()) {
            $ultimoDiaUtil = $ultimoDiaUtil->subDay();
        }
        $ligacoes = array_map(fn (int $i) => ['BillingCall' => ['price' => sprintf('0.%06d', 18_000 + ($i * 7_919) % 60_000)]], range(1, 412));

        // Cada tentativa recebe a resposta de $resposta: 'ok' devolve as ligações, 'recusa' devolve 401.
        $resposta = 'ok';
        Http::fake([
            'my.cloudtalk.io/*' => function () use (&$resposta, $ligacoes) {
                return $resposta === 'ok'
                    ? Http::response(['responseData' => ['itemsCount' => 412, 'pageCount' => 1, 'pageNumber' => 1, 'data' => $ligacoes]])
                    : Http::response(['error' => 'Unauthorized'], 401);
            },
            'olinda.bcb.gov.br/*' => Http::response(['value' => [[
                'cotacaoVenda' => 5.4987,
                'dataHoraCotacao' => $ultimoDiaUtil->format('Y-m-d').' 13:05:00.000',
                'tipoBoletim' => 'Fechamento PTAX',
            ]]]),
        ]);

        // Mês retrasado: a importação automática é recusada, depois dá certo e a despesa é paga.
        // Mês passado: recusada, e a despesa continua aguardando valor (com o botão "Importar valor").
        [$retrasado, $passado] = $despesas->all();
        $tentativas = [
            [$retrasado, 'recusa', $retrasado->competencia->toImmutable()->addMonth()->setTime(6, 0)],
            [$retrasado, 'ok', $retrasado->competencia->toImmutable()->addMonth()->addDay()->setTime(6, 0)],
            [$passado, 'recusa', $hoje->setTime(6, 0)],
        ];

        foreach ($tentativas as [$despesa, $resultado, $quando]) {
            $resposta = $resultado;
            Carbon::setTestNow($quando);
            try {
                app(ImportadorDeValor::class)->importar($despesa->fresh(['recorrencia']));
            } catch (OperacaoInvalida) {
                // A recusa fica registrada na aba Importações, que é o que o manual mostra.
            }
        }
        Carbon::setTestNow();

        $retrasado->refresh();
        $this->pagar($retrasado, ContaPagamento::where('nome', 'Cartão corporativo')->sole(), $retrasado->vencimento->toImmutable());
    }

    private function faturas(CarbonImmutable $hoje): void
    {
        $leituras = [
            'fatura-nuvem-telecom.pdf' => [
                'eh_cobranca' => true,
                'fornecedor_nome' => 'Nuvem Telecom S.A.',
                'fornecedor_documento' => self::cnpj('10000001'),
                'valor_total' => '398.70',
                'vencimento' => $hoje->addDays(9)->format('Y-m-d'),
                'competencia' => $hoje->subMonth()->format('Y-m'),
                'numero_documento' => 'NT-88213',
            ],
            'fatura-nuvem-telecom-agosto.pdf' => [
                'eh_cobranca' => true,
                'fornecedor_nome' => 'Nuvem Telecom S.A.',
                'fornecedor_documento' => self::cnpj('10000001'),
                'valor_total' => '412.30',
                'vencimento' => $hoje->subMonths(3)->format('Y-m-d'),
                'competencia' => $hoje->subMonths(4)->format('Y-m'),
                'numero_documento' => 'NT-71002',
            ],
            'boleto-escritorio-verde.pdf' => [
                'eh_cobranca' => true,
                'fornecedor_nome' => 'Escritório Verde Papelaria Ltda',
                'fornecedor_documento' => self::cnpj('20000001'),
                'valor_total' => '1240.00',
                'vencimento' => $hoje->addDays(6)->format('Y-m-d'),
                'competencia' => $hoje->format('Y-m'),
                'numero_documento' => '000154',
            ],
            'comunicado-reajuste.pdf' => [
                'eh_cobranca' => false,
                'observacao' => 'Carta informando reajuste de preços; não é uma cobrança.',
            ],
        ];

        foreach ($leituras as $arquivo => $dados) {
            $caminho = 'faturas/demonstracao/'.$arquivo;
            Arquivos::disco()->put($caminho, self::pdf($arquivo));

            $fatura = FaturaRecebida::create([
                'origem' => FaturaRecebida::ORIGEM_DRIVE,
                'arquivo_id' => md5($arquivo),
                'nome_arquivo' => $arquivo,
                'caminho' => $caminho,
                'hash' => hash('sha256', $arquivo),
                'tamanho' => 2048,
            ]);

            $fatura->registrarLeitura(LeituraDeFatura::deResposta($dados));
        }
    }

    /**
     * Completa 8 dígitos de raiz com a filial 0001 e os dígitos verificadores.
     */
    private static function cnpj(string $raiz): string
    {
        $numero = str_pad($raiz, 8, '0', STR_PAD_LEFT).'0001';

        foreach ([12, 13] as $tamanho) {
            $soma = 0;

            for ($i = 0; $i < $tamanho; $i++) {
                $soma += (int) $numero[$tamanho - 1 - $i] * ($i % 8 + 2);
            }

            $resto = $soma % 11;
            $numero .= $resto < 2 ? '0' : (string) (11 - $resto);
        }

        return $numero;
    }

    private static function pdf(string $titulo): string
    {
        $texto = str_replace(['(', ')'], '', $titulo);

        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n"
            ."4 0 obj<</Length 60>>stream\nBT /F1 18 Tf 60 760 Td ({$texto}) Tj ET\nendstream endobj\n"
            ."5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }
}
