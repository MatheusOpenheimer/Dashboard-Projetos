<?php
require "conexao.php";
require "funcoesProjeto.php";

// Conta quantas tarefas e subtarefas serão realmente gravadas
// (as que estão com o nome vazio são ignoradas).
function contarItens($tarefasPost)
{
    $total = ["tarefas" => 0, "subtarefas" => 0];

    foreach ($tarefasPost as $tarefa) {
        if (trim($tarefa["nome"] ?? "") === "") {
            continue;
        }

        $total["tarefas"]++;

        foreach (($tarefa["subtarefas"] ?? []) as $subtarefa) {
            if (trim($subtarefa["nome"] ?? "") !== "") {
                $total["subtarefas"]++;
            }
        }
    }

    return $total;
}

/* ==========================================================
   SALVAR O PROJETO (requisição POST via AJAX)
   ========================================================== */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nome = trim($_POST["nome"] ?? "");
    $dataInicio = $_POST["data_inicio"] ?? "";
    $dataPrazo = $_POST["data_prazo"] ?? "";
    $status = $_POST["status"] ?? "pendente";
    $critica = $_POST["critica"] ?? "media";
    $tarefasPost = $_POST["tarefas"] ?? [];

    // Avisa exatamente o que está faltando, inclusive qual tarefa
    $erros = array_merge(
        validarProjeto($nome, $dataInicio, $dataPrazo),
        validarTarefas($tarefasPost)
    );

    if (!empty($erros)) {
        responderAjax(false, "Corrija os itens abaixo antes de salvar:", $erros);
    }

    mysqli_begin_transaction($conn);

    try {
        executar(
            $conn,
            "INSERT INTO projetos (data_inicio, data_prazo, nome, status, critica)
             VALUES (?, ?, ?, ?, ?)",
            "sssss",
            $dataInicio,
            $dataPrazo,
            $nome,
            $status,
            $critica
        );

        $idProjeto = mysqli_insert_id($conn);

        foreach ($tarefasPost as $tarefa) {
            salvarTarefa($conn, $idProjeto, $tarefa);
        }

        mysqli_commit($conn);

        $total = contarItens($tarefasPost);

        responderAjax(true, "Projeto salvo!", [], [
            "total_tarefas"    => $total["tarefas"],
            "total_subtarefas" => $total["subtarefas"]
        ]);
    } catch (Throwable $erro) {
        mysqli_rollback($conn);

        responderAjax(
            false,
            "Não foi possível salvar o projeto: " . $erro->getMessage()
        );
    }
}

// Pessoas disponíveis para atribuição
$pessoas = buscarPessoas($conn);
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Exo+2:ital,wght@0,500;0,700;1,800&family=Public+Sans:wght@400;500;600&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <title>Criação de projeto | CUSTOM</title>
</head>

<body>
    <!-- ===== NAVBAR ===== -->
    <header class="navbar">
        <a href="index.php" class="brand"></a>

        <nav class="nav-links" aria-label="Principal">
            <a href="index.php" class="nav-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 11l9-8 9 8" />
                    <path d="M5 10v10h14V10" />
                </svg>
                Home
            </a>
            <a href="projetos.php" class="nav-btn" aria-current="page">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
                </svg>
                Projetos
            </a>
        </nav>
    </header>

    <!-- ===== CONTEÚDO ===== -->
    <main class="form-page">
        <button type="button" class="voltar" onclick="confirmarSaida(() => history.go(-1))">
            &larr; Voltar para projetos
        </button>

        <div class="page-head">
            <div>
                <h1>Novo projeto</h1>
                <p>Preencha os dados do projeto e cadastre as tarefas iniciais. As subtarefas poderão ser adicionadas
                    depois.</p>
            </div>
        </div>

        <form class="form-card" action="<?= h($_SERVER["PHP_SELF"]) ?>" method="post" novalidate>
            <label class="campo campo-full">Nome do projeto
                <input type="text" name="nome" maxlength="200" required autofocus>
            </label>

            <label class="campo">Data de início
                <input type="date" name="data_inicio" id="data_inicio" required>
            </label>

            <label class="campo">Prazo de entrega
                <input type="date" name="data_prazo" id="data_prazo" required>
            </label>

            <label class="campo">Status
                <select name="status" required>
                    <?php opcoesStatus("pendente"); ?>
                </select>
            </label>

            <label class="campo">Crítica
                <select name="critica" required>
                    <option value="baixa">Baixa</option>
                    <option value="media" selected>Média</option>
                    <option value="alta">Alta</option>
                </select>
            </label>

            <!-- ===== TAREFAS INICIAIS DO PROJETO ===== -->
            <section class="campo-full tarefas-iniciais" aria-labelledby="titulo-tarefas">
                <div class="tarefas-cabecalho">
                    <div>
                        <h2 id="titulo-tarefas">Tarefas iniciais</h2>
                        <p>Adicione as principais atividades. Você poderá incluir subtarefas ao abrir cada tarefa.</p>
                    </div>
                    <button type="button" class="btn-sec" id="botaoAdicionarTarefa">+ Adicionar tarefa</button>
                </div>

                <div id="lista-tarefas">
                    
                </div>

                <p class="tarefas-nota">As tarefas são opcionais neste momento. O projeto pode ser criado sem tarefas.
                </p>
            </section>

            <div class="form-acoes campo-full">
                <button type="button" class="btn-sec" onclick="confirmarSaida(() => history.go(-1))">
                    Cancelar
                </button>
                <button type="submit" class="btn">Salvar projeto</button>
            </div>
        </form>

        <!-- Modal para exibir mensagens de erro e pendências -->
        <div class="modal-erro" id="modalMensagem" hidden>
            <div class="modal-conteudo" role="dialog" aria-modal="true" aria-labelledby="tituloModal">
                <h2 id="tituloModal">Não foi possível salvar</h2>

                <p id="mensagemModal"></p>

                <!-- Lista de pendências (tarefas sem prazo ou sem responsável) -->
                <ul id="listaErrosModal" class="lista-erros"></ul>

                <button type="button" id="fecharModal" class="btn">Entendi</button>
            </div>
        </div>
    </main>

    <!-- Popup de confirmação ao sair -->
    <dialog id="modalConfirmarSaida" class="popup">
        <h2>Tem certeza que deseja sair sem salvar?</h2>
        <p>As informações preenchidas serão perdidas.</p>

        <div class="form-acoes">
            <button type="button" class="btn" id="continuarEditando">Continuar editando</button>
            <button type="button" class="btn btn-delete" id="sairSemSalvar">Sair sem salvar</button>
        </div>
    </dialog>

    <!-- Popup exibido depois que o projeto é salvo -->
    <dialog id="popupSalvo" class="popup">
        <h2>Projeto salvo!</h2>
        <p id="resumoProjetoSalvo"></p>
        <button type="button" class="btn" id="botaoOkSalvo">OK</button>
    </dialog>

    <script src="js/projeto_comum.js"></script>
    <script src="js/validacao_projeto.js"></script>
    <script>
    // ===== ELEMENTOS DA PÁGINA =====
    const inicio = document.getElementById('data_inicio');
    const prazo = document.getElementById('data_prazo');
    const listaTarefas = document.getElementById('lista-tarefas');
    const botaoAdicionarTarefa = document.getElementById('botaoAdicionarTarefa');
    const formCard = document.querySelector('.form-card');
    const popupSalvo = document.getElementById('popupSalvo');
    const resumoProjetoSalvo = document.getElementById('resumoProjetoSalvo');
    const botaoOkSalvo = document.getElementById('botaoOkSalvo');

    // O índice começa em 0, pois as tarefas serão criadas automaticamente.
    let proximoIndiceTarefa = 0;

    // Pessoas disponíveis para atribuição
    const pessoas = <?= json_encode(
            $pessoas,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        ) ?>;

    // A data de início começa com o dia de hoje
    inicio.value = new Date().toLocaleDateString('en-CA');

    // ===== FUNÇÕES AUXILIARES =====

    // Aplica os limites de data nas tarefas e subtarefas.
    function ajustaPrazos() {
        prazo.min = inicio.value;

        document.querySelectorAll('.prazo-tarefa').forEach(campo => {
            campo.min = inicio.value;
            campo.max = prazo.value || '';
        });

        // O prazo da subtarefa não pode passar do prazo da própria tarefa
        document.querySelectorAll('.prazo-subtarefa').forEach(campo => {
            const prazoTarefa = campo.closest('.tarefa-form').querySelector('.prazo-tarefa');

            campo.min = inicio.value;
            campo.max = prazoTarefa.value || prazo.value || '';
        });
    }

    // Esconde o botão de remover quando só existe uma tarefa.
    function atualizaTitulosTarefas() {
        const tarefas = listaTarefas.querySelectorAll('.tarefa-form');

        tarefas.forEach(tarefa => {
            tarefa.querySelector('.remover-tarefa').hidden = tarefas.length === 1;
        });
    }

    // ===== ADICIONAR SUBTAREFA =====
    // "mostrar" é false ao criar as subtarefas padrão na abertura da página,
    // para a tela não rolar até a última subtarefa assim que carregar.
    function adicionarSubtarefa(tarefa, nomeInicial = '', mostrar = true) {
        const indiceTarefa = tarefa.dataset.indice;
        const indiceSubtarefa = Number(tarefa.dataset.proximoSubindice);
        const prefixo = `tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}]`;

        tarefa.dataset.proximoSubindice = indiceSubtarefa + 1;

        const subtarefa = document.createElement('fieldset');
        subtarefa.className = 'subtarefa-form';

        subtarefa.innerHTML = `
                <legend>Subtarefa</legend>
                <button type="button" class="remover-subtarefa">Remover</button>

                <label class="campo campo-full">Nome da subtarefa
                    <input type="text" name="${prefixo}[nome]" maxlength="200" placeholder="Ex.: Criar formulário de login">
                </label>

                <label class="campo campo-full">Descrição (opcional)
                    <textarea name="${prefixo}[descricao]" rows="3" maxlength="1000" placeholder="Descreva o que precisa ser feito"></textarea>
                </label>

                <label class="campo campo-full">Caminho do arquivo (opcional)
                    <input type="text" name="${prefixo}[caminho_arquivo]" maxlength="500" placeholder="Cole o caminho completo do arquivo na rede">
                </label>

                <label class="campo">Prazo da subtarefa
                    <input type="date" name="${prefixo}[data_prazo]" class="prazo-subtarefa">
                </label>

                <label class="campo">Status
                    <select name="${prefixo}[status]">${OPCOES_STATUS}</select>
                </label>

                <fieldset class="campo campo-full responsaveis">
                    <legend>Responsáveis</legend>
                    <div class="chips">
                        ${gerarResponsaveis(`${prefixo}[responsaveis][]`)}
                    </div>
                </fieldset>
            `;

        // Preenche o nome inicial da subtarefa, quando informado.
        subtarefa.querySelector('input[name$="[nome]"]').value = nomeInicial;

        ativarMinimizar(subtarefa);
        tarefa.querySelector('.lista-subtarefas').appendChild(subtarefa);

        ajustaPrazos();

        // Abre a subtarefa nova, leva a tela até ela e foca o nome
        if (mostrar) {
            mostrarItemNovo(subtarefa);
        }
    }

    // ===== ADICIONAR TAREFA =====
    function adicionarTarefa(nomeInicial = '', subtarefasIniciais = []) {
        const indice = proximoIndiceTarefa++;

        const tarefa = document.createElement('fieldset');
        tarefa.className = 'tarefa-form';
        tarefa.dataset.indice = indice;
        tarefa.dataset.proximoSubindice = 0;

        tarefa.innerHTML = `
            <legend>Tarefa</legend>
            <button type="button" class="remover-tarefa" aria-label="Remover tarefa">Remover</button>

            <label class="campo campo-full">Nome da tarefa
                <input type="text" name="tarefas[${indice}][nome]" maxlength="200" placeholder="Nome da tarefa">
            </label>

            <label class="campo campo-full">Descrição (opcional)
                <textarea name="tarefas[${indice}][descricao]" rows="3" maxlength="1000" placeholder="Descreva o que precisa ser feito"></textarea>
            </label>

            <label class="campo campo-full">Caminho do arquivo (opcional)
                <input type="text" name="tarefas[${indice}][caminho_arquivo]" maxlength="500" placeholder="Cole o caminho completo do arquivo na rede">
            </label>

            <label class="campo">Prazo da tarefa
                <input type="date" name="tarefas[${indice}][data_prazo]" class="prazo-tarefa">
            </label>

            <label class="campo">Status
                <select name="tarefas[${indice}][status]">${OPCOES_STATUS}</select>
            </label>

            <fieldset class="campo campo-full responsaveis">
                <legend>Responsáveis</legend>
                <div class="chips">
                    ${gerarResponsaveis(`tarefas[${indice}][responsaveis][]`)}
                </div>
            </fieldset>

            <div class="campo-full subtarefas-iniciais">
                <div class="tarefas-cabecalho">
                    <strong>Subtarefas</strong>
                    <button type="button" class="btn-sec adicionar-subtarefa">
                        + Adicionar subtarefa
                    </button>
                </div>

                <div class="lista-subtarefas"></div>
            </div>
        `;

        // Preenche o nome da tarefa.
        tarefa.querySelector('input[name$="[nome]"]').value = nomeInicial;

        ativarMinimizar(tarefa);
        listaTarefas.appendChild(tarefa);

        // Cria as subtarefas iniciais (sem rolar a tela até elas).
        subtarefasIniciais.forEach(nomeSubtarefa => {
            adicionarSubtarefa(tarefa, nomeSubtarefa, false);
        });

        atualizaTitulosTarefas();
        ajustaPrazos();

        return tarefa;
    }

    // Botão para adicionar novas tarefas manualmente:
    // abre a tarefa nova, leva a tela até ela e foca o nome.
    botaoAdicionarTarefa.addEventListener('click', () => {
        const tarefa = adicionarTarefa();

        mostrarItemNovo(tarefa);
    });

    // ===== EVENTOS DA LISTA DE TAREFAS =====
    listaTarefas.addEventListener('click', evento => {
        const botaoAdicionar = evento.target.closest('.adicionar-subtarefa');
        if (botaoAdicionar) {
            adicionarSubtarefa(botaoAdicionar.closest('.tarefa-form'));
            return;
        }

        const botaoRemoverSub = evento.target.closest('.remover-subtarefa');
        if (botaoRemoverSub) {
            botaoRemoverSub.closest('.subtarefa-form').remove();
            return;
        }

        const botaoRemoverTarefa = evento.target.closest('.remover-tarefa');
        if (botaoRemoverTarefa) {
            botaoRemoverTarefa.closest('.tarefa-form').remove();
            atualizaTitulosTarefas();
        }
    });

    listaTarefas.addEventListener('change', evento => {
        if (evento.target.classList.contains('prazo-tarefa')) {
            ajustaPrazos();
        }
    });

    // ===== EVENTOS DE DATA =====
    inicio.addEventListener('change', ajustaPrazos);
    prazo.addEventListener('change', ajustaPrazos);

    // ===== ENVIO DO FORMULÁRIO =====
    // A validação e o aviso de pendências ficam em js/validacao_projeto.js
    formCard.addEventListener('submit', evento => {
        evento.preventDefault();

        enviarFormulario(formCard, resultado => {
            if (typeof liberarSaida === 'function') liberarSaida();

            resumoProjetoSalvo.textContent =
                `Projeto criado com ${resultado.total_tarefas} tarefa(s) e ${resultado.total_subtarefas} subtarefa(s).`;

            popupSalvo.showModal();
        });
    });

    // O popup de sucesso só fecha pelo botão OK
    popupSalvo.addEventListener('cancel', evento => evento.preventDefault());

    botaoOkSalvo.addEventListener('click', () => {
        window.location.href = 'projetos.php';
    });

    // ===== INICIALIZAÇÃO =====
    // Estrutura padrão de tarefas do projeto.
    const estruturaInicial = [
        {
            nome: 'PLANEJAMENTO',
            subtarefas: []
        },
        {
            nome: 'ENTRADA',
            subtarefas: [
                'especificação técnica',
                'cronograma'
            ]
        },
        {
            nome: 'EXECUÇÃO',
            subtarefas: [
                'validação protótipo',
                'verificação protótipo'
            ]
        },
        {
            nome: 'SAÍDAS',
            subtarefas: []
        },
        {
            nome: 'ALTERAÇÕES',
            subtarefas: []
        },
        {
            nome: 'ANÁLISE CRÍTICA',
            subtarefas: []
        }
    ];

    // Cria automaticamente as tarefas e subtarefas.
    estruturaInicial.forEach(item => {
        adicionarTarefa(item.nome, item.subtarefas);
    });

    iniciarTratamentoDeErros();
    ajustaPrazos();
    </script>
</body>

</html>