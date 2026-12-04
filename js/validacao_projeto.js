/* ==========================================================
   js/validacao_projeto.js
   Código compartilhado por criar_projeto.php e editar_projeto.php:
   validação que avisa QUAL tarefa está incompleta, modal de erros
   e envio do formulário via AJAX.

   A página precisa ter:
   - #data_inicio, #data_prazo, #lista-tarefas, #lista-subprojetos e o formulário .form-card;
   - o modal #modalMensagem (com #mensagemModal, #listaErrosModal e #fecharModal).

   Carregue depois de js/projeto_comum.js.
   ========================================================== */

/* ==========================================================
   VALIDAÇÃO: AVISA QUAL TAREFA ESTÁ INCOMPLETA
   ========================================================== */

// Guarda uma pendência e os campos que devem ficar destacados.
function registrarErro(erros, mensagem, ...campos) {
    erros.push({ mensagem, campos });
}

// Tarefas visíveis (não excluídas) de uma lista, na ordem em que aparecem.
function tarefasDoGrupo(lista) {
    return [...lista.querySelectorAll(':scope > .tarefa-form:not([hidden])')];
}

// Valida tarefas e subtarefas e registra as pendências em "erros".
// As regras são as mesmas do PHP (validarTarefas):
//  - toda tarefa e subtarefa precisa de nome e prazo;
//  - subtarefa sempre precisa de responsável;
//  - tarefa só precisa de responsável se não tiver subtarefas;
//  - tarefa ou subtarefa nova com o nome vazio é ignorada.
// "prefixoRotulo" (ex.: 'Subprojeto "X": ') é colocado antes de cada mensagem.
// "periodo" ('do projeto' ou 'do subprojeto') só muda o texto do aviso de prazo.
function validarTarefas(erros, tarefas, prefixoRotulo = '', periodo = 'do projeto') {
    const registrar = (mensagem, ...campos) => registrarErro(erros, prefixoRotulo + mensagem, ...campos);

    tarefas.forEach((tarefa, i) => {
        const prefixo = tarefa.dataset.prefixo;
        const jaExiste = tarefa.querySelector(`input[name="${prefixo}[id_tarefa]"]`) !== null;

        const campoNome = tarefa.querySelector(`input[name="${prefixo}[nome]"]`);
        const campoPrazo = tarefa.querySelector(`input[name="${prefixo}[data_prazo]"]`);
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
            registrar(`${rotulo}: falta o nome.`, campoNome);
        }

        if (campoPrazo.value === '') {
            registrar(`${rotulo}: falta o prazo.`, campoPrazo);
        } else if (!campoPrazo.checkValidity()) {
            registrar(`${rotulo}: o prazo está fora do período ${periodo}.`, campoPrazo);
        }

        // Responsável da tarefa (só exigido quando não há subtarefas)
        const responsaveisTarefa = tarefa.querySelectorAll(
            `input[name="${prefixo}[responsaveis][]"]:checked`
        );

        if (subtarefas.length === 0 && responsaveisTarefa.length === 0) {
            registrar(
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
                registrar(`${rotuloSub}: falta o nome.`, campoNomeSub);
            }

            if (campoPrazoSub.value === '') {
                registrar(`${rotuloSub}: falta o prazo.`, campoPrazoSub);
            } else if (!campoPrazoSub.checkValidity()) {
                registrar(`${rotuloSub}: o prazo está fora do período permitido.`, campoPrazoSub);
            }

            const responsaveisSub = subtarefa.querySelectorAll('.responsaveis input[type="checkbox"]:checked');

            if (responsaveisSub.length === 0) {
                registrar(
                    `${rotuloSub}: falta pelo menos um responsável.`,
                    subtarefa.querySelector('.responsaveis')
                );
            }
        });
    });
}

// Valida os subprojetos e as tarefas de cada um (mesmas regras do PHP).
function validarSubprojetos(erros) {
    const lista = document.getElementById('lista-subprojetos');
    let numero = 0;
    let comNome = 0;

    lista.querySelectorAll(':scope > .subprojeto-form:not([hidden])').forEach(bloco => {
        const campoNome = bloco.querySelector('input[name$="[nome]"]');
        const nome = campoNome.value.trim();
        const jaExiste = bloco.querySelector('input[name$="[id_subprojeto]"]') !== null;

        // Subprojeto novo deixado vazio é ignorado ao salvar
        if (nome === '' && !jaExiste) return;

        numero++;
        if (nome !== '') comNome++;

        const rotulo = nome ? `Subprojeto "${nome}"` : `Subprojeto ${numero}`;

        if (nome === '') {
            registrarErro(erros, `${rotulo}: falta o nome.`, campoNome);
        }

        // O prazo do subprojeto precisa estar dentro do período do projeto
        const campoPrazo = bloco.querySelector('.prazo-subprojeto');
        let periodoTarefas = 'do projeto';

        if (campoPrazo.value === '') {
            registrarErro(erros, `${rotulo}: falta o prazo.`, campoPrazo);
        } else if (!campoPrazo.checkValidity()) {
            registrarErro(erros, `${rotulo}: o prazo está fora do período do projeto.`, campoPrazo);
        } else {
            // Com o prazo do subprojeto correto, as tarefas ficam dentro dele
            periodoTarefas = 'do subprojeto';
        }

        validarTarefas(
            erros,
            tarefasDoGrupo(bloco.querySelector('.lista-tarefas-subprojeto')),
            `${rotulo}: `,
            periodoTarefas
        );
    });

    if (comNome === 0) {
        registrarErro(erros, 'Cadastre pelo menos um subprojeto.');
    }
}

// Valida projeto, tarefas e subtarefas e devolve a lista de pendências.
function validarFormulario() {
    const erros = [];

    const formulario = document.querySelector('.form-card');
    const inicio = document.getElementById('data_inicio');
    const prazo = document.getElementById('data_prazo');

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

    // --- Estrutura escolhida: subprojetos OU tarefas diretas ---
    const comSubprojetos =
        formulario.querySelector('input[name="tem_subprojetos"]:checked')?.value === '1';

    if (comSubprojetos) {
        validarSubprojetos(erros);
    } else {
        validarTarefas(erros, tarefasDoGrupo(document.getElementById('lista-tarefas')));
    }

    return erros;
}

// Abre os itens recolhidos que escondem o campo, para o usuário conseguir vê-lo.
function expandirAteCampo(campo) {
    for (let pai = campo.parentElement; pai; pai = pai.parentElement) {
        if (pai.hidden && pai.matches('.conteudo-recolhivel, .subprojeto-conteudo')) {
            const botao = pai.parentElement.querySelector(
                ':scope > .alternar-recolhimento, :scope > .alternar-subprojeto'
            );

            if (botao) botao.click();
        }
    }
}

// Destaca em vermelho os campos que têm pendência (abrindo os itens recolhidos).
function destacarErros(erros) {
    erros.forEach(erro => {
        erro.campos.filter(Boolean).forEach(campo => {
            campo.classList.add('invalido');
            expandirAteCampo(campo);
        });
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

    // A tecla Esc também fecha o modal de mensagens
    document.addEventListener('keydown', evento => {
        if (evento.key === 'Escape' && !modal.hidden) fecharModalErro();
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

        // Lê como texto primeiro: se o PHP emitir um aviso/erro em HTML, o JSON quebra
        const texto = await resposta.text();
        let resultado;

        try {
            resultado = JSON.parse(texto);
        } catch (erroJson) {
            abrirModal('O servidor devolveu uma resposta inesperada. Verifique os registros de erro do PHP.');
            return;
        }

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