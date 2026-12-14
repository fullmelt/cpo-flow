# Usuários

*Só para administradores.* Fica em **Administração › Usuários**.

![Lista de usuários](/ajuda/usuarios-lista.jpg)

A lista mostra o **Perfil** de cada pessoa, se o acesso está **Ativo**, se o **2FA** já foi configurado (quem ainda não
configurou faz isso no próximo acesso) e o **Último acesso**.

## Criar um usuário

1. Clique em **Criar usuário**.
2. Em **Dados de acesso**, preencha **Nome**, **E-mail** e **Senha inicial** (pelo menos 12 caracteres, com letras e
   números).
3. Em **Perfil e situação**, escolha o **Perfil**. Os prontos são:
   - **Administrador**: acesso total, inclusive usuários, perfis, integrações e auditoria.
   - **Financeiro**: lança despesas e registra pagamentos.
   - **Aprovador**: aprova ou recusa despesas.
   - **Consulta**: apenas visualiza.

   Os perfis criados em **Perfis e permissões** aparecem na mesma lista.
4. Clique em **Criar**.

![Formulário de usuário](/ajuda/usuario-form.jpg)

Passe a senha inicial à pessoa por um canal seguro (pessoalmente, ou por um cofre de senhas), nunca no mesmo e-mail do
login. No primeiro acesso ela configura o 2FA (veja o capítulo Primeiro acesso) e pode trocar a senha em **Minha conta**.

## Mudar o perfil ou a senha

Clique no usuário, mude o **Perfil** ou preencha **Nova senha** (em branco, a senha continua a mesma) e clique em
**Salvar alterações**. A troca de perfil fica registrada na trilha de ações como **Troca de perfil**.

Você não consegue mudar o seu próprio perfil nem desativar o seu próprio acesso. Isso evita que um administrador tire o
próprio acesso por engano; peça a outro administrador.

## Perfis e permissões

Fica em **Administração › Perfis e permissões**. Cada pessoa tem um perfil, e o perfil diz o que ela pode fazer.

![Lista de perfis](/ajuda/perfis-lista.jpg)

A lista mostra as permissões de cada perfil e quantas pessoas o usam.

### Mudar as permissões de um perfil

1. Clique em **Editar** na linha do perfil.
2. Em **Permissões**, marque ou desmarque o que o perfil pode fazer.
3. Clique em **Salvar alterações**.

![Edição de um perfil](/ajuda/perfil-form.jpg)

A mudança vale na hora para todas as pessoas com aquele perfil, e fica na trilha de ações como **Troca de
permissões**, com a lista de antes e a de depois.

- O **Administrador** não se edita: tem sempre todas as permissões.
- Os perfis prontos (Financeiro, Aprovador, Consulta) mantêm o nome, mas as permissões são suas para mudar. As
  atualizações do sistema não desfazem o que você mudou.
- Você não consegue tirar **Gerenciar usuários e perfis** do perfil que você mesmo usa. Peça a outro administrador.

### Criar um perfil

Quando ninguém dos perfis prontos serve (por exemplo, alguém do Financeiro que também aprova despesas):

1. Clique em **Novo perfil**.
2. Dê um **Nome** e uma **Descrição** curta (aparece ao escolher o perfil no cadastro de usuário).
3. Marque as **Permissões** e clique em **Criar**.

Depois, escolha o perfil novo no cadastro da pessoa. Mesmo com as permissões de lançar e aprovar, ninguém aprova a
despesa que lançou.

Um perfil criado na tela pode ser excluído quando ninguém mais o usa (botão **Excluir** na edição). Os perfis prontos
não se excluem.

## Desativar um usuário

Quando alguém sai da empresa ou não precisa mais do sistema:

1. Clique no usuário.
2. Desligue **Acesso ativo** e clique em **Salvar alterações**.

A sessão da pessoa é encerrada na próxima ação dela, e ela não consegue mais entrar. O histórico fica: as despesas que
ela lançou e as ações dela nas trilhas continuam com o nome dela. Usuários nunca são excluídos. Para devolver o acesso,
ligue **Acesso ativo** de novo.

## Redefinir o 2FA

Quando a pessoa perdeu o celular **e** os códigos de recuperação:

1. Clique no usuário.
2. Clique em **Redefinir 2FA**, no alto da página, e confirme em **Redefinir**.

![Confirmação de redefinição do 2FA](/ajuda/usuario-redefinir-2fa.jpg)

No próximo acesso a pessoa entra com a senha e configura o aplicativo autenticador de novo. A redefinição fica
registrada na trilha de ações.

> Confirme com a pessoa por outro canal (telefone, pessoalmente) antes de redefinir. Quem pede a redefinição por e-mail
> pode não ser quem diz ser.
