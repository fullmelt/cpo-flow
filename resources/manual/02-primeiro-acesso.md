# Primeiro acesso

Quem cria o seu acesso é um administrador do sistema. Você recebe dele o endereço do CPO Flow, o seu e-mail de login e
uma senha inicial, por um canal seguro.

## Entrar

1. Abra o endereço do CPO Flow no navegador. A tela **Entrar** aparece.
2. Digite o **E-mail** e a **Senha** e clique em **Entrar**.
3. Marque **Manter conectado** só no seu próprio computador.

![Tela de login](/ajuda/login.jpg)

Depois de 5 tentativas erradas seguidas, o login fica bloqueado por um minuto. O bloqueio fica registrado na trilha de
acessos.

## Configurar o aplicativo autenticador (2FA)

O CPO Flow pede, além da senha, um código de 6 dígitos gerado no celular. Essa segunda etapa é a **verificação em duas
etapas (2FA)** e é obrigatória para todos. Sem ela, nenhuma página do sistema abre.

No primeiro acesso, logo depois da senha, aparece a página **Configure a verificação em duas etapas**:

![Página de configuração do 2FA](/ajuda/2fa-configurar.jpg)

1. Instale no celular um aplicativo autenticador, como o Google Authenticator ou o Microsoft Authenticator.
2. No aplicativo, toque em adicionar conta e **escaneie o QR code** da tela. Se não conseguir escanear, digite a chave
   que aparece abaixo dele.
3. Digite o **Código do aplicativo** (6 dígitos) e a **Sua senha**. Clique em **Ativar**.
4. **Guarde os 8 códigos de recuperação** num lugar seguro (um gerenciador de senhas, por exemplo). Use **Copiar** ou
   **Baixar**. Eles aparecem só esta vez e servem para entrar se você perder o celular.
5. Clique em **Já guardei, continuar**.

![Os códigos de recuperação](/ajuda/2fa-codigos.jpg)

## Entrar com o código

Nos próximos acessos, depois da senha aparece a tela **Verificação em duas etapas**. Abra o aplicativo autenticador,
digite o código de 6 dígitos do CPO Flow e clique em **Confirmar**. O código muda a cada 30 segundos; se der
"código inválido", espere o próximo. Você tem 5 minutos para digitar o código; depois disso, entre de novo com a senha.

![Pedido do código de 6 dígitos](/ajuda/2fa-codigo.jpg)

Sem o celular? Clique em **Perdi o celular: usar um código de recuperação** e digite um dos códigos que você guardou.
Cada código vale uma vez só.

> Perdeu o celular **e** os códigos de recuperação? Peça a um administrador para **redefinir o 2FA** do seu usuário
> (veja o capítulo Usuários). No acesso seguinte você configura o aplicativo de novo.

## Esqueci a senha

1. Na tela de login, clique em **Esqueci a senha**.
2. Digite o seu e-mail e clique em **Enviar link**.
3. Abra o link que chega por e-mail, digite a senha nova duas vezes e clique em **Salvar senha**. Depois entre com ela
   (o código do aplicativo continua o mesmo).

Por segurança, a mensagem depois de **Enviar link** é sempre a mesma, exista o e-mail ou não. Se o e-mail não chegar,
peça a um administrador para definir uma senha nova para você.

A senha precisa ter **pelo menos 12 caracteres, com letras e números**. O sistema também recusa senhas que já apareceram
em vazamentos conhecidos na internet.

## Minha conta

No menu (botão **☰**), clique em **Minha conta**.

![Minha conta](/ajuda/minha-conta.jpg)

- **Seus dados**: muda o seu nome e o e-mail de login. Para trocar o e-mail, o sistema pede a **Senha atual**.
- **Aviso de vencimento**: escolha **Com 1, 3, 5, 7 ou 15 dias de antecedência** e clique em **Salvar aviso** para
  receber um e-mail nos dias úteis, por volta das 7h30, com as contas **atrasadas** e as que **vencem** até lá, cada uma
  com o link para a despesa. Se não houver nenhuma, o e-mail não vem. Para parar, escolha **Não receber**. Só aparece
  para quem vê as despesas.
- **Senha**: digite a **Senha atual**, a nova e a confirmação e clique em **Trocar senha**. Nos outros aparelhos em que
  você estava conectado, o sistema pede login de novo.
- **Verificação em duas etapas**: mostra quantos códigos de recuperação ainda valem.
  - **Gerar novos códigos**: use se os códigos acabaram ou se eles podem ter sido vistos por outra pessoa. Os antigos
    deixam de valer.
  - **Trocar aplicativo**: use para trocar de celular. Confirme com a senha e o código do aplicativo atual (se perdeu o
    celular, use um código de recuperação no lugar); em seguida o sistema mostra um QR code novo para o celular novo.
- **Sair**: encerra a sessão. Use sempre em computador compartilhado.
