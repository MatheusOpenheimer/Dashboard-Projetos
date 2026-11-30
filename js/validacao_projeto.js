/* ==========================================================
   js/validacao_projeto.js
   Código compartilhado por criar_projeto.php e editar_projeto.php:
   validação que avisa QUAL tarefa está incompleta, modal de erros
   e envio do formulário via AJAX.

   A página precisa ter:
   - #data_inicio, #data_prazo, #lista-tarefas e o formulário .form-card;
   - o modal #modalMensagem (com #mensagemModal, #listaErrosModal e #fecharModal);
   - uma constante `pessoas` (lista de responsáveis) no script da própria página.

   Carregue depois de js/projeto_comum.js e antes do script da página.
   ========================================================== */

// Opções de status usadas nas tarefas e subtarefas novas
const OPCOES_STATUS = `
    <option value="pendente" selected>Pendente</option>
    <option value="andamento">Em andamento</option>
    <option value="concluido">Concluído</option>
`;

/* ==========================================================
   FUNÇÕES AUXILIARES
   ========================================================== */

// Escapa os nomes para inserção segura no HTML
function escaparHTML(texto) {
    return String(texto).replace(/[&<>"']/g, caractere => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[caractere]));
}

// Gera os checkboxes de responsáveis de uma tarefa ou subtarefa.
function gerarResponsaveis(nomeCampo) {
    return pessoas.map(pessoa => `
        <label class="chip">
            <input type="checkbox" name="${nomeCampo}" value="${Number(pessoa.cod_pessoa)}">
            <span>${escaparHTML(pessoa.nome)}</span>
        </label>
    `).join('');
}

// Ativa o recurso de minimizar (definido em projeto_comum.js), se existir.
function ativarMinimizar(elemento) {
    if (typeof tornarMinimizavel === 'function') tornarMinimizavel(elemento);
}

// Mostra uma tarefa ou subtarefa recém-criada: abre se estiver recolhida,
// leva a tela até ela e coloca o cursor no campo de nome.
function mostrarItemNovo(item) {
    // Se o item nasceu recolhido, clica no botão de minimizar para abri-lo
    const botaoAbrir = item.querySelector('[aria-expanded="false"]');
    if (botaoAbrir) botaoAbrir.click();

    // A margem evita que a barra de navegação fique por cima do item
    item.style.scrollMarginTop = '90px';
    item.scrollIntoView({ behavior: 'smooth', block: 'start' });

    // O foco só funciona com o conteúdo visível; preventScroll evita brigar com a rolagem acima
    const campoNome = item.querySelector('input[name$="[nome]"]');
    if (campoNome) campoNome.focus({ preventScroll: true });
}

/* ==========================================================
   VALIDAÇÃO: AVISA QUAL TAREFA ESTÁ INCOMPLETA
   ========================================================== */

// Guarda uma pendência e os campos que devem ficar destacados.
function registrarErro(erros, mensagem, ...campos) {
    erros.push({ mensagem, campos });
}

// Valida projeto, tarefas e subtarefas e devolve a lista de pendências.
// As regras são as mesmas do PHP (validarProjeto e validarTarefas):
//  - toda tarefa e subtarefa precisa de nome e prazo;
//  - subtarefa sempre precisa de responsável;
//  - tarefa só precisa de responsável se não tiver subtarefas;
//  - tarefa ou subtarefa nova com o nome vazio é ignorada.
function validarFormulario() {
    const erros = [];

    const formulario = document.querySelector('.form-card');
    const inicio = document.getElementById('data_inicio');
    const prazo = document.getElementById('data_prazo');
    const listaTarefas = document.getElementById('lista-tarefas');

    // Limpa os destaques da validação anterior
    formulario.querySelectorAll('.invalido').forEach(el => el.classList.remove('invalido'));

    // --- Dados do projeto ---
    const campoNomeProjeto = formulario.querySelector('input[name="nome"]');

    if (campoNomeProjeto.value.trim() === '') {
        registrarErro(erros, 'Projeto: falta o nome.', campoNomeProjeto);
    }

    if (inicio.value === '') {
        registrarErro(erros, 'Projeto: falta a data de início.', inicio);
    }

    if (prazo.value === '') {
        registrarErro(erros, 'Projeto: falta o prazo de entrega.', prazo);
    } else if (!prazo.checkValidity()) {
        registrarErro(erros, 'Projeto: o prazo de entrega não pode ser anterior à data de início.', prazo);
    }

    // --- Tarefas ---
    listaTarefas.querySelectorAll('.tarefa-form:not([hidden])').forEach((tarefa, i) => {
        const indice = tarefa.dataset.indice;
        const jaExiste = tarefa.querySelector(`input[name="tarefas[${indice}][id_tarefa]"]`) !== null;

        const campoNome = tarefa.querySelector(`input[name="tarefas[${indice}][nome]"]`);
        const campoPrazo = tarefa.querySelector(`input[name="tarefas[${indice}][data_prazo]"]`);
        const nome = campoNome.value.trim();

        // Tarefa nova deixada vazia é ignorada ao salvar
        if (nome === '' && !jaExiste) return;

        const rotulo = nome ? `Tarefa "${nome}"` : `Tarefa ${i + 1}`;

        // Separa as subtarefas que realmente serão salvas
        const subtarefas = [];

        tarefa.querySelectorAll('.subtarefa-form:not([hidden])').forEach((subtarefa, j) => {
            const subJaExiste = subtarefa.querySelector('input[name$="[id_subtarefa]"]') !== null;
            const campoNomeSub = subtarefa.querySelector('input[name$="[nome]"]');

            if (campoNomeSub.value.trim() === '' && !subJaExiste) return;

            subtarefas.push({ subtarefa, campoNomeSub, numero: j + 1 });
        });

        // Nome e prazo da tarefa
        if (nome === '') {
            registrarErro(erros, `${rotulo}: falta o nome.`, campoNome);
        }

        if (campoPrazo.value === '') {
            registrarErro(erros, `${rotulo}: falta o prazo.`, campoPrazo);
        } else if (!campoPrazo.checkValidity()) {
            registrarErro(erros, `${rotulo}: o prazo está fora do período do projeto.`, campoPrazo);
        }

        // Responsável da tarefa (só exigido quando não há subtarefas)
        const responsaveisTarefa = tarefa.querySelectorAll(
            `input[name="tarefas[${indice}][responsaveis][]"]:checked`
        );

        if (subtarefas.length === 0 && responsaveisTarefa.length === 0) {
            registrarErro(
                erros,
                `${rotulo}: falta pelo menos um responsável.`,
                tarefa.querySelector('.responsaveis')
            );
        }

        // Nome, prazo e responsável de cada subtarefa
        subtarefas.forEach(({ subtarefa, campoNomeSub, numero }) => {
            const nomeSub = campoNomeSub.value.trim();
            const rotuloSub = (nomeSub ? `Subtarefa "${nomeSub}"` : `Subtarefa ${numero}`) + ` (${rotulo})`;
            const campoPrazoSub = subtarefa.querySelector('input[name$="[data_prazo]"]');

            if (nomeSub === '') {
                registrarErro(erros, `${rotuloSub}: falta o nome.`, campoNomeSub);
            }

            if (campoPrazoSub.value === '') {
                registrarErro(erros, `${rotuloSub}: falta o prazo.`, campoPrazoSub);
            } else if (!campoPrazoSub.checkValidity()) {
                registrarErro(erros, `${rotuloSub}: o prazo está fora do período permitido.`, campoPrazoSub);
            }

            const responsaveisSub = subtarefa.querySelectorAll('.responsaveis input[type="checkbox"]:checked');

            if (responsaveisSub.length === 0) {
                registrarErro(
                    erros,
                    `${rotuloSub}: falta pelo menos um responsável.`,
                    subtarefa.querySelector('.responsaveis')
                );
            }
        });
    });

    return erros;
}

// Destaca em vermelho os campos que têm pendência.
function destacarErros(erros) {
    erros.forEach(erro => {
        erro.campos.filter(Boolean).forEach(campo => campo.classList.add('invalido'));
    });
}

// Tira o destaque do campo assim que o usuário corrige.
function limparDestaque(evento) {
    evento.target.classList.remove('invalido');

    const grupoResponsaveis = evento.target.closest('.responsaveis');
    if (grupoResponsaveis) grupoResponsaveis.classList.remove('invalido');
}

/* ==========================================================
   MODAL DE MENSAGENS
   ========================================================== */

// Mostra uma mensagem e, se houver, a lista de pendências.
function abrirModal(mensagem, erros = []) {
    const listaErros = document.getElementById('listaErrosModal');

    document.getElementById('mensagemModal').textContent = mensagem;

    listaErros.innerHTML = '';
    erros.forEach(texto => {
        const item = document.createElement('li');
        item.textContent = texto;
        listaErros.appendChild(item);
    });

    document.getElementById('modalMensagem').hidden = false;
    document.getElementById('fecharModal').focus();
}

function fecharModalErro() {
    document.getElementById('modalMensagem').hidden = true;

    // Leva o usuário até o primeiro campo com pendência
    const primeiroInvalido = document.querySelector('.form-card .invalido');
    if (primeiroInvalido) {
        primeiroInvalido.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

// Liga os eventos do modal e do destaque. Chame uma vez na inicialização da página.
function iniciarTratamentoDeErros() {
    const formulario = document.querySelector('.form-card');
    const modal = document.getElementById('modalMensagem');

    formulario.addEventListener('input', limparDestaque);
    formulario.addEventListener('change', limparDestaque);

    document.getElementById('fecharModal').addEventListener('click', fecharModalErro);
    modal.addEventListener('click', evento => {
        if (evento.target === modal) fecharModalErro();
    });
}

/* ==========================================================
   ENVIO DO FORMULÁRIO (AJAX)
   Valida, envia e, se o PHP aprovar, chama aoSalvar(resultado).
   Se algo estiver errado, mostra o modal com a lista de pendências.
   ========================================================== */
async function enviarFormulario(formulario, aoSalvar) {
    // Confere tudo antes de enviar e avisa o que está faltando
    const erros = validarFormulario();

    if (erros.length > 0) {
        destacarErros(erros);
        abrirModal('Corrija os itens abaixo antes de salvar:', erros.map(erro => erro.mensagem));
        return;
    }

    const botaoSalvar = formulario.querySelector('button[type="submit"]');
    const textoOriginal = botaoSalvar.textContent;
    let salvou = false;

    botaoSalvar.disabled = true;
    botaoSalvar.textContent = 'Salvando...';

    try {
        const resposta = await fetch(formulario.action, {
            method: 'POST',
            body: new FormData(formulario),
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });

        const resultado = await resposta.json();

        if (resultado.sucesso) {
            salvou = true;
            aoSalvar(resultado);
            return;
        }

        abrirModal(
            resultado.mensagem || 'Ocorreu um erro ao salvar o projeto.',
            resultado.erros || []
        );
    } catch (erro) {
        abrirModal('Não foi possível comunicar com o servidor. Verifique sua conexão e tente novamente.');
    } finally {
        // Depois de salvar, o botão continua bloqueado para não duplicar o projeto
        if (!salvou) {
            botaoSalvar.disabled = false;
            botaoSalvar.textContent = textoOriginal;
        }
    }
}