# Integrações

*Só para administradores.* Fica em **Administração › Integrações**, no menu **☰**. Aqui se ligam os sistemas de fora com que o CPO Flow
conversa.

![Lista de integrações](/ajuda/integracoes-lista.jpg)

| Integração | Para que serve |
| --- | --- |
| **CloudTalk** | Busca o custo mensal da telefonia (licenças + ligações) para as despesas das recorrências do tipo "Vem de integração". |
| **Google Drive (faturas)** | A pasta onde chegam as faturas em PDF. |
| **Claude (leitura de faturas)** | Lê os PDFs das faturas e sugere a categoria das despesas novas. É cobrado pela Anthropic por uso. |

Cada linha mostra se a integração está **Ativa** e, quando faltam chaves, a marca **Faltam credenciais**. No CloudTalk,
**Última importação** mostra a última busca de valor e se deu certo.

## Configurar uma integração

1. Clique na integração (ou em **Configurar**, à direita).
2. Em **Credenciais**, cole as chaves pedidas. Veja abaixo onde conseguir cada uma.
3. Em **Configuração**, preencha os campos da integração, quando houver.
4. Marque **Ativa** e clique em **Salvar**.
5. Abra de novo e clique em **Testar conexão**, no rodapé. A mensagem verde confirma que está tudo certo; a vermelha diz
   o que falta. O teste só fica disponível depois que as chaves foram salvas.

![Configuração do CloudTalk](/ajuda/integracao-cloudtalk.jpg)

> **As chaves ficam guardadas criptografadas e nunca voltam para a tela.** Depois de salvas, os campos aparecem vazios,
> com a marca **salva** ao lado do nome. Deixe em branco para manter a chave atual; preencha só para trocar. As chaves
> também não aparecem na trilha de ações. Nunca mande uma chave por e-mail ou chat: cole direto nesta tela.

### CloudTalk

- **Credenciais**: **API Key ID** e **API Key Secret**. No CloudTalk: Account › Settings › API Keys.
- **Moeda da cobrança**: dólar ou euro, como vem na fatura do CloudTalk.
- **Licenças por mês, na moeda da cobrança**: a soma das licenças (agentes, números) cobradas todo mês, no formato
  1.234,56. Zero se não houver.
- **Acréscimo sobre o valor convertido (%)**: IOF e spread do cartão (ex.: 6,38), para o valor chegar perto da fatura do
  cartão. Zero para usar só a cotação.

### Google Drive (faturas)

1. No Google Cloud, crie uma **conta de serviço** e gere uma chave **JSON** (IAM › Contas de serviço › Chaves ›
   Adicionar chave › JSON).
2. Cole o conteúdo inteiro do arquivo em **Chave da conta de serviço (JSON)** e salve.
3. Abaixo de **Pasta das faturas** aparece o e-mail da conta de serviço. No Drive, **compartilhe a pasta das faturas com
   esse e-mail, como leitor**.
4. Cole o link da pasta em **Pasta das faturas**, marque **Ativa**, salve e teste a conexão.

O Drive precisa da integração do Claude ativa para ler as faturas.

### Claude (leitura de faturas)

- **Chave da API**: no Console da Anthropic (platform.claude.com) › API keys › Create key.

Com o Claude ativo, as faturas são lidas automaticamente e a categoria das despesas novas é sugerida pela descrição
quando não há histórico.

## Quando algo para de funcionar

- O teste de conexão diz exatamente o que está errado (chave recusada, pasta não compartilhada, sem conexão).
- Para trocar uma chave, cole a nova no campo e salve; a antiga é substituída.
- Para parar uma integração, desmarque **Ativa** e salve. Nada se perde: as despesas e as faturas já recebidas continuam.
