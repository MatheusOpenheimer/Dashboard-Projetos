
// ===== RECOLHER E EXPANDIR TAREFAS E SUBTAREFAS =====

function tornarMinimizavel(elemento) {
    const legenda = elemento.querySelector(':scope > legend');
    const textoOriginal = legenda.textContent;
    const campoNome = elemento.querySelector('input[name$="[nome]"]');
    const conteudo = document.createElement('div');

    conteudo.className = 'conteudo-recolhivel';

    const botao = document.createElement('button');
    botao.type = 'button';
    botao.className = 'btn-sec alternar-recolhimento';
    botao.textContent = '+ Expandir';
    botao.setAttribute('aria-expanded', 'false');

    // Elementos que permanecem visíveis.
    const elementosFixos = [
        legenda,
        elemento.querySelector(':scope > .remover-tarefa'),
        elemento.querySelector(':scope > .remover-subtarefa')
    ];

    // Move os campos para dentro da área recolhível.
    Array.from(elemento.children).forEach(filho => {
        if (!elementosFixos.includes(filho)) {
            conteudo.appendChild(filho);
        }
    });

    legenda.after(botao);
    elemento.appendChild(conteudo);

    // Inicia o elemento recolhido.
    conteudo.hidden = true;

    const nome = campoNome ? campoNome.value.trim() : '';
    legenda.textContent = nome || textoOriginal;

    botao.addEventListener('click', () => {
        conteudo.hidden = !conteudo.hidden;

        if (conteudo.hidden) {
            const nome = campoNome ? campoNome.value.trim() : '';

            legenda.textContent = nome || textoOriginal;
            botao.textContent = '+ Expandir';
        } else {
            legenda.textContent = textoOriginal;
            botao.textContent = '− Recolher';
        }

        botao.setAttribute('aria-expanded', String(!conteudo.hidden));
    });
}
// ===== CONFIRMAÇÃO AO SAIR DA PÁGINA =====

const modalConfirmarSaida = document.getElementById('modalConfirmarSaida');
const botaoContinuarEditando = document.getElementById('continuarEditando');
const botaoSairSemSalvar = document.getElementById('sairSemSalvar');

let acaoSaida = null;
let permitirSaida = false;

// Abre o modal e guarda a ação que será executada caso confirme.
function confirmarSaida(acao) {
    acaoSaida = acao;

    if (typeof modalConfirmarSaida.showModal === 'function') {
        modalConfirmarSaida.showModal();
    } else {
        modalConfirmarSaida.hidden = false;
    }
}

// Fecha o modal.
function fecharModalSaida() {
    if (typeof modalConfirmarSaida.close === 'function') {
        modalConfirmarSaida.close();
    } else {
        modalConfirmarSaida.hidden = true;
    }
}

// Fecha o modal e permanece na página.
botaoContinuarEditando.addEventListener('click', () => {
    fecharModalSaida();
    acaoSaida = null;
});

// Confirma a saída.
botaoSairSemSalvar.addEventListener('click', () => {
    if (acaoSaida) {
        permitirSaida = true;
        fecharModalSaida();
        acaoSaida();
    }
});

// Intercepta os links de navegação, como Home e Projetos.
document.querySelectorAll('a[href]:not([target="_blank"])').forEach(link => {
    link.addEventListener('click', evento => {
        evento.preventDefault();

        const destino = link.href;

        confirmarSaida(() => {
            window.location.href = destino;
        });
    });
});

// Permite que os outros scripts liberem a saída após salvar.
function liberarSaida() {
    permitirSaida = true;
}

// Aviso padrão do navegador ao fechar ou atualizar a aba.
window.addEventListener('beforeunload', evento => {
    if (!permitirSaida) {
        evento.preventDefault();
        evento.returnValue = '';
    }
});
