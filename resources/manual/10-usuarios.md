# Usuários

*Só para administradores.* Fica em **Administração › Usuários**. No alto da tela, as abas **Usuários** e **Perfis e
permissões** levam de uma à outra.

![Lista de usuários](/ajuda/usuarios-lista.jpg)

Cada linha mostra o nome, o e-mail e o **perfil** da pessoa e, à direita, o **último acesso** (ou "Nunca acessou").
A etiqueta **2FA pendente** marca quem ainda não configurou o aplicativo autenticador (faz isso no próximo acesso), e
**Você** marca a sua própria linha.

Os botões **Ativos**, **Desativados** e **Todos** escolhem quem aparece, com a contagem ao lado. Use **Buscar usuário**
para achar por nome, e-mail ou perfil, e o seletor **Perfil** para ver só quem tem um perfil.

## Criar um usuário

1. Clique em **+ Usuário**, no alto da tela.
2. Preencha **Nome**, **E-mail** e **Senha inicial** (pelo menos 12 caracteres, com letras e números). O botão
   **Mostrar** deixa ver o que foi digitado.
3. Escolha o **Perfil**. Os prontos são:
   - **Administrador**: acesso total, inclusive usuários, perfis, integrações e auditoria.
   - **Financeiro**: lança despesas e registra pagamentos.
   - **Aprovador**: aprova ou recusa despesas.
   - **Consulta**: apenas visualiza.

   Os perfis criados em **Perfis e permissões** aparecem na mesma lista.
4. Clique em **Salvar**.

![Formulário de usuário](/ajuda/usuario-form.jpg)

Passe a senha inicial à pessoa por um canal seguro (pessoalmente, ou por um cofre de senhas), nunca no mesmo e-mail do
login. No primeiro acesso ela configura o 2FA (veja o capítulo Primeiro acesso) e pode trocar a senha em **Minha conta**.

## Mudar o perfil ou a senha

Clique no usuário, mude o **Perfil** ou preencha **Nova senha** (em branco, a senha continua a mesma) e clique em
**Salvar**. A troca de perfil fica registrada na trilha de ações como **Troca de perfil**.

Você não consegue mudar o seu próprio perfil nem desativar o seu próprio acesso: na sua própria linha, esses campos
aparecem travados. Isso evita que um administrador tire o
próprio acesso por engano; peça a outro administrador.

## Perfis e permissões

Fica em **Administração › Perfis e permissões**. Cada pessoa tem um perfil, e o perfil diz o que ela pode fazer.

![Lista de perfis](/ajuda/perfis-lista.jpg)

Cada perfil aparece com a descrição, as permissões e, à direita, quantas pessoas o usam. O **Administrador** leva a
etiqueta **Todas as permissões, sempre**, os perfis que vêm com o sistema levam **Pronto do sistema**, e o perfil que
você usa leva **Seu perfil**. No alto da tela fica o resumo da **Aprovação de despesas**, com o botão **Configurar**
(veja o capítulo Aprovação).

### Mudar as permissões de um perfil

1. Clique no perfil.
2. Em **Permissões**, marque ou desmarque o que o perfil pode fazer (**Marcar todas** marca ou desmarca tudo de uma
   vez).
3. Clique em **Salvar**.

![Edição de um perfil](/ajuda/perfil-form.jpg)

A mudança vale na hora para todas as pessoas com aquele perfil, e fica na trilha de ações como **Troca de
permissões**, com a lista de antes e a de depois.

- O **Administrador** não se edita: tem sempre todas as permissões.
- Os perfis prontos (Financeiro, Aprovador, Consulta) mantêm o nome, mas as permissões são suas para mudar. As
  atualizações do sistema não desfazem o que você mudou.
- Você não consegue tirar **Gerenciar usuários e perfis** do perfil que você mesmo usa. Peça a outro administrador.

### Criar um perfil

Quando ninguém dos perfis prontos serve (por exemplo, alguém do Financeiro que também aprova despesas):

1. Clique em **+ Perfil**, no alto da tela.
2. Dê um **Nome** e uma **Descrição** curta (aparece ao escolher o perfil no cadastro de usuário).
3. Marque as **Permissões** e clique em **Salvar**.

Depois, escolha o perfil novo no cadastro da pessoa. Mesmo com as permissões de lançar e aprovar, ninguém aprova a
despesa que lançou.

Um perfil criado na tela pode ser excluído quando ninguém mais o usa: clique nele, depois em **Excluir** (no canto
esquerdo, embaixo) e confirme. Os perfis prontos não se excluem.

## Desativar um usuário

Quando alguém sai da empresa ou não precisa mais do sistema:

1. Clique no usuário.
2. Desmarque **Acesso ativo** e clique em **Salvar**.

A sessão da pessoa é encerrada na próxima ação dela, e ela não consegue mais entrar. O histórico fica: as despesas que
ela lançou e as ações dela nas trilhas continuam com o nome dela. Usuários nunca são excluídos. Para devolver o acesso,
marque **Acesso ativo** de novo (o botão **Desativados** mostra quem está fora).

## Redefinir o 2FA

Quando a pessoa perdeu o celular **e** os códigos de recuperação:

1. Clique no usuário.
2. Clique em **Redefinir 2FA** (no canto esquerdo, embaixo; só aparece para quem já configurou o 2FA) e confirme em
   **Redefinir**.

![Confirmação de redefinição do 2FA](/ajuda/usuario-redefinir-2fa.jpg)

No próximo acesso a pessoa entra com a senha e configura o aplicativo autenticador de novo. A redefinição fica
registrada na trilha de ações.

> Confirme com a pessoa por outro canal (telefone, pessoalmente) antes de redefinir. Quem pede a redefinição por e-mail
> pode não ser quem diz ser.
