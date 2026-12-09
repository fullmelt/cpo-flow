{{--
    O menu começa recolhido (só os ícones). Na primeira visita depois desta mudança, grava
    "fechado" no lugar que o Filament usa; a partir daí vale o que a pessoa
    escolher no botão do menu.
--}}
<script>
    (() => {
        try {
            if (localStorage.getItem('cpo:menu:escondido') === null) {
                localStorage.setItem('filament:sidebar:open', 'false');
                localStorage.setItem('filament:sidebar:desktop_open', 'false');
                localStorage.setItem('cpo:menu:escondido', '1');
            }
        } catch (erro) {}
    })();
</script>
