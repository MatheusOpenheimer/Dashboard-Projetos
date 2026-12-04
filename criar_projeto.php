<?php
require "conexao.php";
require "funcoesProjeto.php";

// Conta quantas tarefas e subtarefas serão realmente gravadas
// (as que estão com o nome vazio são ignoradas).
function contarItens($tarefasPost)
{
    $total = ["tarefas" => 0, "subtarefas" => 0];

    foreach ($tarefasPost as $tarefa) {
        if (campoTexto($tarefa, "nome") === "") {
            continue;
        }

        $total["tarefas"]++;

        $subtarefas = is_array($tarefa["subtarefas"] ?? null) ? $tarefa["subtarefas"] : [];

        foreach ($subtarefas as $subtarefa) {
            if (campoTexto($subtarefa, "nome") !== "") {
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
    $dataInicio = trim($_POST["data_inicio"] ?? "");
    $dataPrazo = trim($_POST["data_prazo"] ?? "");
    $status = valorPermitido($_POST["status"] ?? "", statusValidos(), "pendente");
    $critica = valorPermitido($_POST["critica"] ?? "", CRITICIDADES, "media");
    $temSubprojetos = ($_POST["tem_subprojetos"] ?? "0") === "1";
    $tarefasPost = postLista("tarefas");
    $subprojetosPost = postLista("subprojetos");

    $erros = array_merge(
        validarProjeto($nome, $dataInicio, $dataPrazo),
        validarEstrutura($temSubprojetos, $tarefasPost, $subprojetosPost, $dataInicio, $dataPrazo)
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

        if ($temSubprojetos) {
            foreach ($subprojetosPost as $subprojeto) {
                salvarSubprojeto($conn, $idProjeto, $subprojeto);
            }
        } else {
            foreach ($tarefasPost as $tarefa) {
                salvarTarefa($conn, $idProjeto, $tarefa);
            }
        }

        atualizarStatusProjeto($conn, $idProjeto);
        mysqli_commit($conn);

        if ($temSubprojetos) {
            $total = ["tarefas" => 0, "subtarefas" => 0];

            foreach ($subprojetosPost as $subprojeto) {
                $tarefasDoSubprojeto = is_array($subprojeto["tarefas"] ?? null) ? $subprojeto["tarefas"] : [];
                $contagem = contarItens($tarefasDoSubprojeto);

                $total["tarefas"] += $contagem["tarefas"];
                $total["subtarefas"] += $contagem["subtarefas"];
            }
        } else {
            $total = contarItens($tarefasPost);
        }

        responderAjax(true, "Projeto salvo!", [], [
            "total_tarefas"    => $total["tarefas"],
            "total_subtarefas" => $total["subtarefas"]
        ]);
    } catch (Throwable $erro) {
        mysqli_rollback($conn);

        // O detalhe técnico vai para o log do servidor, não para o usuário
        registrarErroInterno($erro);

        responderAjax(false, "Não foi possível salvar o projeto. Tente novamente em instantes.");
    }
}

// Pessoas disponíveis para atribuição
$pessoas = buscarPessoas($conn);

// Opções seguras para colocar dentro de <script>
const JSON_SEGURO = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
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
    <link rel="stylesheet" href="subprojeto.css">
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
        <button type="button" class="voltar" onclick="confirmarSaida(() => { location.href = 'projetos.php'; })">
            &larr; Voltar para projetos
        </button>

        <div class="page-head">
            <div>
                <h1>Novo projeto</h1>
                <p>Preencha os dados do projeto e escolha como deseja organizar as atividades.</p>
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

            <fieldset class="campo campo-full">
                <legend>Organização do projeto</legend>
                <label><input type="radio" name="tem_subprojetos" value="0" checked> Não possui subprojetos (tarefas diretamente no projeto)</label>
                <label><input type="radio" name="tem_subprojetos" value="1"> Sim, possui subprojetos</label>
            </fieldset>

            <section class="campo-full" id="area-subprojetos" hidden>
                <div class="tarefas-cabecalho">
                    <div><h2>Subprojetos</h2><p>Crie os subprojetos e organize as tarefas de cada um.</p></div>
                    <button type="button" class="btn-sec" id="adicionarSubprojeto">+ Adicionar subprojeto</button>
                </div>
                <div id="lista-subprojetos"></div>
            </section>

            <!-- ===== TAREFAS INICIAIS DO PROJETO ===== -->
            <section class="campo-full tarefas-iniciais" id="area-tarefas-diretas" aria-labelledby="titulo-tarefas">
                <div class="tarefas-cabecalho">
                    <div>
                        <h2 id="titulo-tarefas">Tarefas iniciais</h2>
                        <p>Adicione as principais atividades. Você poderá incluir subtarefas ao abrir cada tarefa.</p>
                    </div>
                    <button type="button" class="btn-sec" id="botaoAdicionarTarefa">+ Adicionar tarefa</button>
                </div>

                <div id="lista-tarefas"></div>

                <p class="tarefas-nota">As tarefas são opcionais neste momento. O projeto pode ser criado sem tarefas.
                </p>
            </section>

            <div class="form-acoes campo-full">
                <button type="button" class="btn-sec" onclick="confirmarSaida(() => { location.href = 'projetos.php'; })">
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
    const popupSalvo = document.getElementById('popupSalvo');
    const resumoProjetoSalvo = document.getElementById('resumoProjetoSalvo');
    const botaoOkSalvo = document.getElementById('botaoOkSalvo');

    // A data de início começa com o dia de hoje
    document.getElementById('data_inicio').value = new Date().toLocaleDateString('en-CA');

    iniciarFormularioProjeto({
        pessoas: <?= json_encode($pessoas, JSON_SEGURO) ?>,
        rotulosStatus: <?= json_encode(ROTULOS_STATUS, JSON_SEGURO) ?>,
        aoSalvar: resultado => {
            resumoProjetoSalvo.textContent =
                `Projeto criado com ${resultado.total_tarefas} tarefa(s) e ${resultado.total_subtarefas} subtarefa(s).`;

            popupSalvo.showModal();
        }
    });

    // O popup de sucesso só fecha pelo botão OK.
    // location.replace evita que o "Voltar" do navegador reabra o formulário em branco.
    popupSalvo.addEventListener('cancel', evento => evento.preventDefault());
    botaoOkSalvo.addEventListener('click', () => location.replace('projetos.php'));

    // Estrutura padrão de tarefas do projeto (criada recolhida, sem rolar a tela).
    const estruturaInicial = [
        { nome: 'PLANEJAMENTO', subtarefas: [] },
        { nome: 'ENTRADA', subtarefas: ['especificação técnica', 'cronograma'] },
        { nome: 'EXECUÇÃO', subtarefas: ['validação protótipo', 'verificação protótipo'] },
        { nome: 'SAÍDAS', subtarefas: [] },
        { nome: 'ALTERAÇÕES', subtarefas: [] },
        { nome: 'ANÁLISE CRÍTICA', subtarefas: [] }
    ];

    estruturaInicial.forEach(item => {
        adicionarTarefa({ nome: item.nome, subtarefas: item.subtarefas, mostrar: false });
    });
    </script>
</body>

</html>