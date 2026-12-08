# Primeiro acesso

Quem cria o seu acesso é um administrador do sistema. Você recebe dele o endereço do CPO Flow, o seu e-mail de login e
uma senha inicial, por um canal seguro.

## Entrar

1. Abra o endereço do CPO Flow no navegador.
2. Digite o **E-mail** e a **Senha** e clique em **Login**.
3. Marque **Lembre de mim** só no seu próprio computador.

![Tela de login](/ajuda/login.jpg)

Depois de 5 tentativas erradas seguidas, o login fica bloqueado por alguns segundos. O bloqueio fica registrado na
trilha de acessos.

## Configurar o aplicativo autenticador (2FA)

O CPO Flow pede, além da senha, um código de 6 dígitos gerado no celular. Essa segunda etapa é a **autenticação de dois
fatores (2FA)** e é obrigatória para todos. Sem ela, nenhuma página do sistema abre.

No primeiro acesso, logo depois da senha, aparece a página **Configurar autenticação de dois fatores (2FA)**:

![Página de configuração do 2FA](/ajuda/2fa-configurar.jpg)

1. Instale no celular um aplicativo autenticador, como o Google Authenticator ou o Microsoft Authenticator.
2. Clique em **Configurar**.
3. No aplicativo, toque em adicionar conta e **escaneie o QR Code** da tela. Se não conseguir escanear, digite o código
   que aparece abaixo dele.
4. Digite o código de 6 dígitos que o aplicativo mostra e a sua **Senha atual**. Clique em **Próximo**.

![Primeira etapa: QR Code, código e senha](/ajuda/2fa-app.jpg)

5. **Guarde os 8 códigos de recuperação** num lugar seguro (um cofre de senhas, por exemplo). Use **copiar** ou
   **baixar**. Eles aparecem só esta vez e servem para entrar se você perder o celular.
6. Clique em **Ativar app autenticador** e depois em **Continuar**.

![Segunda etapa: os códigos de recuperação](/ajuda/2fa-recuperacao.jpg)

## Entrar com o código

Nos próximos acessos, depois da senha aparece a tela **Verifique sua identidade**. Abra o aplicativo autenticador,
digite o código de 6 dígitos do CPO Flow e clique em **Confirmar login**. O código muda a cada 30 segundos; se der
"código inválido", espere o próximo.

![Pedido do código de 6 dígitos](/ajuda/2fa-codigo.jpg)

Sem o celular? Clique em **Usar um código de recuperação** e digite um dos códigos que você guardou. Cada código vale
uma vez só.

> Perdeu o celular **e** os códigos de recuperação? Peça a um administrador para **redefinir o 2FA** do seu usuário
> (veja o capítulo Usuários). No acesso seguinte você configura o aplicativo de novo.

## Esqueci a senha

1. Na tela de login, clique em **Esqueceu sua senha?**.
2. Digite o seu e-mail e clique em **Enviar email**.
3. Abra o link que chega por e-mail, digite a nova senha duas vezes e clique em **Redefinir senha**.

Se o e-mail não chegar, peça a um administrador para definir uma senha nova para você.

A senha precisa ter **pelo menos 12 caracteres, com letras e números**. O sistema também recusa senhas que já apareceram
em vazamentos conhecidos na internet.

## Seu perfil

Clique no círculo com as suas iniciais, no canto superior direito, para abrir o menu da sua conta:

- **Perfil**: muda o seu nome, e-mail e senha, e cuida do 2FA.
- **Tema**: claro, escuro ou o mesmo do computador.
- **Sair**: encerra a sessão. Use sempre em computador compartilhado.

![Página de perfil](/ajuda/perfil.jpg)

Na página **Perfil**:

- Para trocar a senha, preencha **Nova senha** e **Confirmar nova senha**. Para trocar a senha ou o e-mail, o sistema
  pede a **Senha atual**. Clique em **Salvar alterações**.
- Em **Autenticação de dois fatores (2FA)**:
  - **Gerar novos códigos de recuperação**: use se acabaram os códigos ou se eles podem ter sido vistos por outra
    pessoa. Os antigos deixam de valer.
  - **Desativar**: use para trocar de celular. Como o 2FA é obrigatório, o sistema leva você na hora para configurar o
    aplicativo no celular novo.
