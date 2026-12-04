/* ==========================================================
   js/projeto_comum.js
   Código compartilhado por criar_projeto.php e editar_projeto.php:
   recolher/expandir itens, adicionar/remover tarefas, subtarefas e
   subprojetos, troca de organização do projeto e aviso ao sair.

   A página precisa ter:
   - o formulário .form-card, #data_inicio, #data_prazo, #lista-tarefas,
     #area-tarefas-diretas, #area-subprojetos, #lista-subprojetos,
     #botaoAdicionarTarefa e #adicionarSubprojeto;
   - o <dialog id="modalConfirmarSaida"> com #continuarEditando e #sairSemSalvar.

   Carregue antes de js/validacao_projeto.js e chame
   iniciarFormularioProjeto({...}) no script da própria página.
   ========================================================== */

/* ==========================================================
   ESTADO E ELEMENTOS (preenchidos em iniciarFormularioProjeto)
   ========================================================== */
const estadoProjeto = {
    pessoas: [],
    rotulosStatus: {},
    editando: false,
    proximoIndiceTarefa: 0,
    proximoIndiceSubprojeto: 0
};

let formProjeto, listaTarefas, listaSubprojetos, areaSubprojetos, areaTarefasDiretas;

const PLACEHOLDER_ARQUIVO = 'Ex.: \\\\SERVIDOR\\Projetos\\contrato.pdf';

// Campo oculto que guarda o id de cada tipo de item já gravado no banco
const CAMPO_ID_POR_TIPO = {
    'tarefa-form': 'id_tarefa',
    'subtarefa-form': 'id_subtarefa',
    'subprojeto-form': 'id_subprojeto'
};

/* ==========================================================
   FUNÇÕES AUXILIARES
   ========================================================== */

// Escapa texto para inserção segura no HTML
function escaparHTML(texto) {
    return String(texto).replace(/[&<>"']/g, caractere => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[caractere]));
}

// Opções do <select> de status (a lista vem do PHP, em ROTULOS_STATUS)
function opcoesStatusHTML(statusAtual = 'pendente') {
    return Object.entries(estadoProjeto.rotulosStatus).map(([valor, rotulo]) =>
        `<option value="${escaparHTML(valor)}"${valor === statusAtual ? ' selected' : ''}>${escaparHTML(rotulo)}</option>`
    ).join('');
}

// Gera os checkboxes de responsáveis de uma tarefa ou subtarefa
function gerarResponsaveis(nomeCampo) {
    return estadoProjeto.pessoas.map(pessoa => `
        <label class="chip">
            <input type="checkbox" name="${nomeCampo}" value="${Number(pessoa.cod_pessoa)}">
            <span>${escaparHTML(pessoa.nome)}</span>
        </label>
    `).join('');
}

// Prazo do subprojeto em que o campo está. Devolve vazio se o campo não está em
// um subprojeto ou se o prazo dele passou do prazo do projeto (nesse caso vale o do projeto).
function prazoDoSubprojetoDe(campo) {
    const bloco = campo.closest('.subprojeto-form');
    const campoPrazo = bloco ? bloco.querySelector('.prazo-subprojeto') : null;
    const prazoSubprojeto = campoPrazo ? campoPrazo.value : '';
    const prazoProjeto = document.getElementById('data_prazo').value;

    return prazoSubprojeto && (!prazoProjeto || prazoSubprojeto <= prazoProjeto) ? prazoSubprojeto : '';
}

// Aplica os limites de data:
//   projeto  >  subprojeto  >  tarefa  >  subtarefa
// Cada nível não pode passar do prazo do nível acima (se ele já foi preenchido).
function ajustaPrazos() {
    const inicio = document.getElementById('data_inicio');
    const prazo = document.getElementById('data_prazo');

    prazo.min = inicio.value;

    // O prazo do subprojeto fica dentro do período do projeto
    document.querySelectorAll('.prazo-subprojeto').forEach(campo => {
        campo.min = inicio.value;
        campo.max = prazo.value || '';
    });

    // O prazo da tarefa fica dentro do período do projeto
    // ou do subprojeto, quando a tarefa está em um
    document.querySelectorAll('.prazo-tarefa').forEach(campo => {
        campo.min = inicio.value;
        campo.max = prazoDoSubprojetoDe(campo) || prazo.value || '';
    });

    // O prazo da subtarefa não pode passar do prazo da própria tarefa
    document.querySelectorAll('.prazo-subtarefa').forEach(campo => {
        const prazoTarefa = campo.closest('.tarefa-form').querySelector('.prazo-tarefa');

        campo.min = inicio.value;
        campo.max = prazoTarefa.value || prazoDoSubprojetoDe(campo) || prazo.value || '';
    });
}

// Abre o item recém-criado, leva a tela até ele e foca o nome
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
   RECOLHER E EXPANDIR TAREFAS E SUBTAREFAS
   ========================================================== */

function tornarMinimizavel(elemento) {
    const legenda = elemento.querySelector(':scope > legend');
    const campoNome = elemento.querySelector('input[name$="[nome]"]');
    const conteudo = document.createElement('div');

    conteudo.className = 'conteudo-recolhivel';

    // O título numerado ("Tarefa 2") fica em data-titulo, pois a numeração muda
    // quando itens são adicionados ou removidos.
    if (!legenda.dataset.titulo) legenda.dataset.titulo = legenda.textContent;

    const botao = document.createElement('button');
    botao.type = 'button';
    botao.className = 'btn-sec alternar-recolhimento';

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

    // Recolhido mostra o nome do item na legenda; aberto mostra o título numerado.
    function atualizarLegenda() {
        const nome = campoNome ? campoNome.value.trim() : '';

        legenda.textContent = conteudo.hidden && nome ? nome : legenda.dataset.titulo;
        botao.textContent = conteudo.hidden ? '+ Expandir' : '− Recolher';
        botao.setAttribute('aria-expanded', String(!conteudo.hidden));
    }

    // Permite que atualizaTitulos() refaça a legenda depois de renumerar.
    elemento.atualizarLegenda = atualizarLegenda;

    botao.addEventListener('click', () => {
        conteudo.hidden = !conteudo.hidden;
        atualizarLegenda();
    });

    // Inicia o elemento recolhido.
    conteudo.hidden = true;
    atualizarLegenda();
}

/* ==========================================================
   TÍTULOS NUMERADOS
   ========================================================== */

function definirTitulo(item, titulo) {
    const legenda = item.querySelector(':scope > legend');

    legenda.dataset.titulo = titulo;

    if (typeof item.atualizarLegenda === 'function') {
        item.atualizarLegenda();
    } else {
        legenda.textContent = titulo;
    }
}

// Renumera tarefas, subtarefas e subprojetos visíveis.
function atualizaTitulos() {
    const gruposDeTarefas = [
        listaTarefas,
        ...listaSubprojetos.querySelectorAll('.lista-tarefas-subprojeto')
    ];

    gruposDeTarefas.forEach(grupo => {
        grupo.querySelectorAll(':scope > .tarefa-form:not([hidden])').forEach((tarefa, i) => {
            definirTitulo(tarefa, `Tarefa ${i + 1}`);
        });
    });

    document.querySelectorAll('.lista-subtarefas').forEach(lista => {
        lista.querySelectorAll(':scope > .subtarefa-form:not([hidden])').forEach((subtarefa, i) => {
            definirTitulo(subtarefa, `Subtarefa ${i + 1}`);
        });
    });

    listaSubprojetos.querySelectorAll(':scope > .subprojeto-form:not([hidden])').forEach((bloco, i) => {
        definirTitulo(bloco, `Subprojeto ${i + 1}`);
    });
}

/* ==========================================================
   MODELOS (HTML) DE TAREFA, SUBTAREFA E SUBPROJETO
   ========================================================== */

function htmlSubtarefa(prefixo) {
    return `
        <legend>Subtarefa</legend>
        <button type="button" class="remover-subtarefa">Remover subtarefa</button>

        <label class="campo campo-full">Nome da subtarefa
            <input type="text" name="${prefixo}[nome]" maxlength="200" placeholder="Ex.: Criar formulário de login">
        </label>

        <label class="campo campo-full">Descrição (opcional)
            <textarea name="${prefixo}[descricao]" rows="3" maxlength="1000" placeholder="Descreva o que precisa ser feito"></textarea>
        </label>

        <label class="campo campo-full">Caminho do arquivo (opcional)
            <input type="text" name="${prefixo}[caminho_arquivo]" maxlength="500" placeholder="${escaparHTML(PLACEHOLDER_ARQUIVO)}">
        </label>

        <label class="campo">Prazo da subtarefa
            <input type="date" name="${prefixo}[data_prazo]" class="prazo-subtarefa">
        </label>

        <label class="campo">Status
            <select name="${prefixo}[status]">${opcoesStatusHTML()}</select>
        </label>

        <fieldset class="campo campo-full responsaveis">
            <legend>Responsáveis</legend>
            <div class="chips">
                ${gerarResponsaveis(`${prefixo}[responsaveis][]`)}
            </div>
        </fieldset>
    `;
}

function htmlTarefa(prefixo) {
    return `
        <legend>Tarefa</legend>
        <button type="button" class="remover-tarefa" aria-label="Remover tarefa">Remover tarefa</button>

        <label class="campo campo-full">Nome da tarefa
            <input type="text" name="${prefixo}[nome]" maxlength="200" placeholder="Nome da tarefa">
        </label>

        <label class="campo campo-full">Descrição (opcional)
            <textarea name="${prefixo}[descricao]" rows="3" maxlength="1000" placeholder="Descreva o que precisa ser feito"></textarea>
        </label>

        <label class="campo campo-full">Caminho do arquivo (opcional)
            <input type="text" name="${prefixo}[caminho_arquivo]" maxlength="500" placeholder="${escaparHTML(PLACEHOLDER_ARQUIVO)}">
        </label>

        <label class="campo">Prazo da tarefa
            <input type="date" name="${prefixo}[data_prazo]" class="prazo-tarefa">
        </label>

        <label class="campo">Status
            <select name="${prefixo}[status]">${opcoesStatusHTML()}</select>
        </label>

        <fieldset class="campo campo-full responsaveis">
            <legend>Responsáveis</legend>
            <div class="chips">
                ${gerarResponsaveis(`${prefixo}[responsaveis][]`)}
            </div>
        </fieldset>

        <section class="campo-full subtarefas-container subtarefas-iniciais">
            <div class="subtarefas-cabecalho tarefas-cabecalho">
                <strong>Subtarefas</strong>
                <button type="button" class="btn-sec adicionar-subtarefa">+ Adicionar subtarefa</button>
            </div>

            <div class="lista-subtarefas" data-proximo-indice="0"></div>
        </section>
    `;
}

function htmlSubprojeto(indice) {
    const pausar = estadoProjeto.editando ? `
            <label class="campo campo-full">
                <input type="checkbox" name="subprojetos[${indice}][pausado]" value="1">
                Pausar subprojeto
            </label>` : '';

    return `
        <legend>Subprojeto</legend>
        <button type="button" class="btn-sec alternar-subprojeto" aria-expanded="true">Recolher subprojeto</button>
        <div class="subprojeto-conteudo">
            <button type="button" class="remover-tarefa remover-subprojeto">Remover subprojeto</button>

            <label class="campo campo-full">Nome do subprojeto
                <input type="text" name="subprojetos[${indice}][nome]" maxlength="200" required>
            </label>

            <label class="campo campo-full">Descrição (opcional)
                <textarea name="subprojetos[${indice}][descricao]" rows="2" maxlength="1000"></textarea>
            </label>

            <label class="campo">Prazo do subprojeto
                <input type="date" name="subprojetos[${indice}][data_prazo]" class="prazo-subprojeto">
            </label>

            <label class="campo">Status
                <select name="subprojetos[${indice}][status]">${opcoesStatusHTML()}</select>
            </label>
            ${pausar}
            <div class="campo-full">
                <div class="tarefas-cabecalho">
                    <strong>Tarefas do subprojeto</strong>
                    <button type="button" class="btn-sec adicionar-tarefa-subprojeto">+ Adicionar tarefa</button>
                </div>
                <div class="lista-tarefas-subprojeto"></div>
            </div>
        </div>
    `;
}

/* ==========================================================
   ADICIONAR ITENS
   ========================================================== */

// Gera o prefixo de nome de uma tarefa nova. O contador só cresce (nunca se
// baseia na quantidade de filhos), então dois itens jamais recebem o mesmo nome
// no POST, mesmo depois de remover tarefas.
function novoPrefixoTarefa(base) {
    return `${base}[${estadoProjeto.proximoIndiceTarefa++}]`;
}

// "mostrar" é false ao criar itens automáticos (estrutura padrão), para a
// tela não rolar até o último item assim que a página carrega.
function adicionarSubtarefa(tarefa, nomeInicial = '', mostrar = true) {
    const lista = tarefa.querySelector('.lista-subtarefas');
    const indice = Number(lista.dataset.proximoIndice || 0);
    const prefixo = `${tarefa.dataset.prefixo}[subtarefas][${indice}]`;

    lista.dataset.proximoIndice = indice + 1;

    const subtarefa = document.createElement('fieldset');
    subtarefa.className = 'subtarefa-form';
    subtarefa.innerHTML = htmlSubtarefa(prefixo);
    subtarefa.querySelector('input[name$="[nome]"]').value = nomeInicial;

    tornarMinimizavel(subtarefa);
    lista.appendChild(subtarefa);

    atualizaTitulos();
    ajustaPrazos();

    if (mostrar) mostrarItemNovo(subtarefa);

    return subtarefa;
}

function adicionarTarefa({
    nome = '',
    subtarefas = [],
    base = 'tarefas',
    destino = listaTarefas,
    mostrar = true
} = {}) {
    const prefixo = novoPrefixoTarefa(base);

    const tarefa = document.createElement('fieldset');
    tarefa.className = 'tarefa-form';
    tarefa.dataset.prefixo = prefixo;
    tarefa.innerHTML = htmlTarefa(prefixo);
    tarefa.querySelector('input[name$="[nome]"]').value = nome;

    tornarMinimizavel(tarefa);
    destino.appendChild(tarefa);

    subtarefas.forEach(nomeSubtarefa => adicionarSubtarefa(tarefa, nomeSubtarefa, false));

    atualizaTitulos();
    ajustaPrazos();

    if (mostrar) mostrarItemNovo(tarefa);

    return tarefa;
}

function adicionarSubprojeto({ comTarefaInicial = true } = {}) {
    const indice = estadoProjeto.proximoIndiceSubprojeto++;

    const bloco = document.createElement('fieldset');
    bloco.className = 'subprojeto-form campo-full';
    bloco.dataset.indice = indice;
    bloco.innerHTML = htmlSubprojeto(indice);

    listaSubprojetos.appendChild(bloco);

    if (comTarefaInicial) {
        adicionarTarefa({
            base: `subprojetos[${indice}][tarefas]`,
            destino: bloco.querySelector('.lista-tarefas-subprojeto'),
            mostrar: false
        });
    }

    atualizaTitulos();
    ajustaPrazos();

    return bloco;
}

/* ==========================================================
   REMOVER ITENS
   Item já gravado no banco: fica oculto e recebe o campo "excluir"
   (o PHP apaga ao salvar). Item novo: sai do formulário.
   ========================================================== */
function removerItem(item) {
    const tipo = Object.keys(CAMPO_ID_POR_TIPO).find(classe => item.classList.contains(classe));
    const campoId = item.querySelector(`input[name$="[${CAMPO_ID_POR_TIPO[tipo]}]"]`);

    if (!campoId) {
        item.remove();
        return;
    }

    const campoExcluir = document.createElement('input');
    campoExcluir.type = 'hidden';
    campoExcluir.name = campoId.name.replace(/\[id_[a-z]+\]$/, '[excluir]');
    campoExcluir.value = '1';

    item.appendChild(campoExcluir);
    item.hidden = true;
}

/* ==========================================================
   MOVER TAREFAS ENTRE "DIRETAS" E "SUBPROJETOS"
   ========================================================== */

// Troca o prefixo dos nomes de todos os campos da tarefa (e das subtarefas dela).
function mudarPrefixoTarefa(tarefa, novoPrefixo) {
    const antigo = tarefa.dataset.prefixo;

    tarefa.querySelectorAll('[name]').forEach(campo => {
        if (campo.name.startsWith(antigo)) {
            campo.name = novoPrefixo + campo.name.slice(antigo.length);
        }
    });

    tarefa.dataset.prefixo = novoPrefixo;
}

function moverTarefaParaSubprojeto(tarefa, bloco) {
    mudarPrefixoTarefa(tarefa, novoPrefixoTarefa(`subprojetos[${bloco.dataset.indice}][tarefas]`));
    bloco.querySelector('.lista-tarefas-subprojeto').appendChild(tarefa);
}

// Ao escolher "Sim, possui subprojetos": leva as tarefas para o primeiro subprojeto.
function organizarComSubprojetos() {
    const bloco = listaSubprojetos.querySelector(':scope > .subprojeto-form:not([hidden])')
        || adicionarSubprojeto({ comTarefaInicial: false });

    listaTarefas.querySelectorAll(':scope > .tarefa-form').forEach(tarefa => {
        moverTarefaParaSubprojeto(tarefa, bloco);
    });

    areaSubprojetos.hidden = false;
    areaTarefasDiretas.hidden = true;
}

// Ao escolher "Não possui subprojetos": traz as tarefas de volta ao projeto.
function organizarSemSubprojetos() {
    listaSubprojetos.querySelectorAll('.tarefa-form').forEach(tarefa => {
        const subprojetoExcluido = tarefa.closest('.subprojeto-form[hidden]') !== null;

        mudarPrefixoTarefa(tarefa, `tarefas[${estadoProjeto.proximoIndiceTarefa++}]`);
        listaTarefas.appendChild(tarefa);

        // Tarefas de um subprojeto que o usuário já tinha excluído continuam excluídas
        if (subprojetoExcluido && !tarefa.hidden) removerItem(tarefa);
    });

    listaSubprojetos.innerHTML = '';
    areaSubprojetos.hidden = true;
    areaTarefasDiretas.hidden = false;
}

/* ==========================================================
   PÁGINA DE EDIÇÃO: PREPARA OS ITENS GERADOS PELO PHP
   ========================================================== */
function prepararItensExistentes() {
    // O PHP lista todas as tarefas em #lista-tarefas; o prefixo vem do índice dele
    listaTarefas.querySelectorAll(':scope > .tarefa-form').forEach(tarefa => {
        tarefa.dataset.prefixo = `tarefas[${tarefa.dataset.indice}]`;
    });

    // Distribui as tarefas nos subprojetos a que pertencem
    const blocos = [...listaSubprojetos.querySelectorAll(':scope > .subprojeto-form')];

    if (blocos.length > 0) {
        blocos.forEach(bloco => {
            const tarefasDoBloco = listaTarefas.querySelectorAll(
                `:scope > .tarefa-form[data-id-subprojeto="${bloco.dataset.idSubprojeto}"]`
            );

            tarefasDoBloco.forEach(tarefa => moverTarefaParaSubprojeto(tarefa, bloco));
        });

        // Sobras (sem subprojeto) vão para o primeiro
        listaTarefas.querySelectorAll(':scope > .tarefa-form').forEach(tarefa => {
            moverTarefaParaSubprojeto(tarefa, blocos[0]);
        });
    }

    // Deixa tarefas e subtarefas recolhidas
    document.querySelectorAll('.tarefa-form').forEach(tarefa => {
        tornarMinimizavel(tarefa);
        tarefa.querySelectorAll('.subtarefa-form').forEach(subtarefa => tornarMinimizavel(subtarefa));
    });
}

/* ==========================================================
   EVENTOS DO FORMULÁRIO
   ========================================================== */
function ligarEventosDoFormulario() {
    // Um único ouvinte de cliques para todos os botões do formulário
    formProjeto.addEventListener('click', evento => {
        const botao = evento.target.closest('button');
        if (!botao) return;

        if (botao.id === 'botaoAdicionarTarefa') {
            adicionarTarefa();
            marcarAlterado();
        } else if (botao.id === 'adicionarSubprojeto') {
            adicionarSubprojeto();
            marcarAlterado();
        } else if (botao.matches('.alternar-subprojeto')) {
            const conteudo = botao.closest('.subprojeto-form').querySelector('.subprojeto-conteudo');

            conteudo.hidden = !conteudo.hidden;
            botao.setAttribute('aria-expanded', String(!conteudo.hidden));
            botao.textContent = conteudo.hidden ? 'Expandir subprojeto' : 'Recolher subprojeto';
        } else if (botao.matches('.remover-subprojeto')) {
            // Este botão também tem a classe remover-tarefa; por isso é tratado antes
            removerItem(botao.closest('.subprojeto-form'));
            atualizaTitulos();
            marcarAlterado();
        } else if (botao.matches('.adicionar-tarefa-subprojeto')) {
            const bloco = botao.closest('.subprojeto-form');

            adicionarTarefa({
                base: `subprojetos[${bloco.dataset.indice}][tarefas]`,
                destino: bloco.querySelector('.lista-tarefas-subprojeto')
            });
            marcarAlterado();
        } else if (botao.matches('.adicionar-subtarefa')) {
            adicionarSubtarefa(botao.closest('.tarefa-form'));
            marcarAlterado();
        } else if (botao.matches('.remover-subtarefa')) {
            removerItem(botao.closest('.subtarefa-form'));
            atualizaTitulos();
            marcarAlterado();
        } else if (botao.matches('.remover-tarefa')) {
            removerItem(botao.closest('.tarefa-form'));
            atualizaTitulos();
            marcarAlterado();
        }
    });

    formProjeto.addEventListener('change', evento => {
        if (evento.target.matches('#data_inicio, #data_prazo, .prazo-subprojeto, .prazo-tarefa')) {
            ajustaPrazos();
        }

        if (evento.target.name === 'tem_subprojetos') {
            if (evento.target.value === '1') {
                organizarComSubprojetos();
            } else {
                organizarSemSubprojetos();
            }

            atualizaTitulos();
            ajustaPrazos();
        }
    });

    // Qualquer digitação ou seleção conta como alteração (usado no aviso ao sair)
    formProjeto.addEventListener('input', marcarAlterado);
}

/* ==========================================================
   INICIALIZAÇÃO
   opcoes: { pessoas, rotulosStatus, editando, proximoIndiceTarefa,
             proximoIndiceSubprojeto, aoSalvar(resultado) }
   ========================================================== */
function iniciarFormularioProjeto(opcoes) {
    estadoProjeto.pessoas = opcoes.pessoas;
    estadoProjeto.rotulosStatus = opcoes.rotulosStatus;
    estadoProjeto.editando = Boolean(opcoes.editando);
    estadoProjeto.proximoIndiceTarefa = opcoes.proximoIndiceTarefa || 0;
    estadoProjeto.proximoIndiceSubprojeto = opcoes.proximoIndiceSubprojeto || 0;

    formProjeto = document.querySelector('.form-card');
    listaTarefas = document.getElementById('lista-tarefas');
    listaSubprojetos = document.getElementById('lista-subprojetos');
    areaSubprojetos = document.getElementById('area-subprojetos');
    areaTarefasDiretas = document.getElementById('area-tarefas-diretas');

    if (estadoProjeto.editando) prepararItensExistentes();

    ligarEventosDoFormulario();
    iniciarTratamentoDeErros();

    // A validação e o aviso de pendências ficam em js/validacao_projeto.js
    formProjeto.addEventListener('submit', evento => {
        evento.preventDefault();

        enviarFormulario(formProjeto, resultado => {
            liberarSaida();
            opcoes.aoSalvar(resultado);
        });
    });

    atualizaTitulos();
    ajustaPrazos();
}

/* ==========================================================
   CONFIRMAÇÃO AO SAIR DA PÁGINA
   Só pergunta se o usuário realmente alterou alguma coisa.
   ========================================================== */

const modalConfirmarSaida = document.getElementById('modalConfirmarSaida');
const botaoContinuarEditando = document.getElementById('continuarEditando');
const botaoSairSemSalvar = document.getElementById('sairSemSalvar');

let acaoSaida = null;
let permitirSaida = false;
let alterado = false;

function marcarAlterado() {
    alterado = true;
}

// Executa a ação direto se nada mudou; senão, abre o modal e guarda a ação.
function confirmarSaida(acao) {
    if (!alterado) {
        permitirSaida = true;
        acao();
        return;
    }

    acaoSaida = acao;

    if (!modalConfirmarSaida.open) {
        modalConfirmarSaida.showModal();
    }
}

// Permite que outros scripts liberem a saída após salvar.
function liberarSaida() {
    permitirSaida = true;
}

// Fecha o modal e permanece na página.
botaoContinuarEditando.addEventListener('click', () => {
    modalConfirmarSaida.close();
    acaoSaida = null;
});

// Confirma a saída.
botaoSairSemSalvar.addEventListener('click', () => {
    modalConfirmarSaida.close();

    if (acaoSaida) {
        permitirSaida = true;
        acaoSaida();
    }
});

// Intercepta os links de navegação, como Home e Projetos.
document.addEventListener('click', evento => {
    const link = evento.target.closest('a[href]');

    if (!link || !alterado || link.target === '_blank') return;
    if (evento.ctrlKey || evento.metaKey || evento.shiftKey) return;
    if (link.getAttribute('href').startsWith('#')) return;

    evento.preventDefault();

    const destino = link.href;

    confirmarSaida(() => {
        window.location.href = destino;
    });
});

// Aviso padrão do navegador ao fechar ou atualizar a aba.
window.addEventListener('beforeunload', evento => {
    if (alterado && !permitirSaida) {
        evento.preventDefault();
        evento.returnValue = '';
    }
});