<?php
require "conexao.php";
require "funcoesProjeto.php";

/* ==========================================================
   SALVAR ALTERAÇÕES (requisição POST via AJAX)
   ========================================================== */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = filter_input(INPUT_POST, "id_projeto", FILTER_VALIDATE_INT);

    if (!$id) {
        responderAjax(false, "Projeto inválido.");
    }

    $projetoAtual = buscarProjeto($conn, $id);

    if ($projetoAtual === null) {
        responderAjax(false, "Projeto não encontrado.");
    }

    $nome = trim($_POST["nome"] ?? "");
    $dataInicio = trim($_POST["data_inicio"] ?? "");
    $dataPrazo = trim($_POST["data_prazo"] ?? "");
    $critica = valorPermitido($_POST["critica"] ?? "", CRITICIDADES, "media");
    $naoViavel = isset($_POST["nao_viavel"]);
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
        // Só reativa automaticamente se estava não viável
        // e o checkbox foi desmarcado.
        $reativar = ($projetoAtual["status"] === "nao_viavel" && !$naoViavel);

        executar(
            $conn,
            "UPDATE projetos
             SET data_inicio = ?,
                 data_prazo = ?,
                 nome = ?,
                 critica = ?,
                 status = IF(? = 1, 'nao_viavel', status),
                 ativo = CASE
                     WHEN ? = 1 THEN 0
                     WHEN ? = 1 THEN 1
                     ELSE ativo
                 END
             WHERE id_projeto = ?",
            "ssssiiii",
            $dataInicio,
            $dataPrazo,
            $nome,
            $critica,
            (int) $naoViavel,
            (int) $naoViavel,
            (int) $reativar,
            $id
        );

        if ($temSubprojetos) {
            // No modo com subprojetos o formulário só envia $subprojetosPost:
            // as tarefas vêm dentro de cada subprojeto. Tarefas que ainda estavam
            // diretas no projeto são atualizadas por salvarTarefa() (que aceita
            // tarefa direta ou de subprojeto) e movidas para o subprojeto.
            $primeiroIdSubprojeto = null;

            foreach ($subprojetosPost as $subprojeto) {
                $idSalvo = salvarSubprojeto($conn, $id, $subprojeto);

                if ($primeiroIdSubprojeto === null && $idSalvo > 0) {
                    $primeiroIdSubprojeto = $idSalvo;
                }
            }

            if ($primeiroIdSubprojeto !== null) {
                // Tarefas antigas que não vieram no formulário também vão para o
                // primeiro subprojeto (IDs, subtarefas e responsáveis preservados).
                moverTarefasParaSubprojeto($conn, $id, $primeiroIdSubprojeto);
            }
        } else {
            // ATENÇÃO: as tarefas dos subprojetos voltam para o projeto ANTES de
            // apagar os subprojetos (o ON DELETE CASCADE apagaria as tarefas).
            moverTarefasDosSubprojetosParaProjeto($conn, $id);

            foreach ($tarefasPost as $tarefa) {
                salvarTarefa($conn, $id, $tarefa);
            }
        }

        atualizarStatusProjeto($conn, $id, !$naoViavel);
        mysqli_commit($conn);

        responderAjax(true, "Projeto atualizado com sucesso!");
    } catch (Throwable $erro) {
        mysqli_rollback($conn);

        // O detalhe técnico vai para o log do servidor, não para o usuário
        registrarErroInterno($erro);

        responderAjax(false, "Não foi possível salvar as alterações. Tente novamente em instantes.");
        //responderAjax(false, "DEBUG: " . $erro->getMessage());
    }
}

/* ==========================================================
   BUSCAR DADOS PARA EXIBIR O FORMULÁRIO (requisição GET)
   ========================================================== */
$idProjeto = (int) ($_GET["id"] ?? 0);

$projeto = buscarProjeto($conn, $idProjeto);

if (!$projeto) {
    http_response_code(404);
    die("Projeto não encontrado.");
}

// Pessoas disponíveis para atribuição
$pessoas = buscarPessoas($conn);

// Subprojetos vinculados ao projeto
$subprojetos = buscarTodos(executar(
    $conn,
    "SELECT * FROM subprojetos WHERE id_projeto = ? ORDER BY id_subprojeto",
    "i",
    $idProjeto
));

// Tarefas do projeto (diretas e de subprojetos), indexadas pelo id
$tarefas = [];

$linhasTarefas = buscarTodos(executar(
    $conn,
    "SELECT *
     FROM tarefas
     WHERE " . TAREFA_DO_PROJETO . "
     ORDER BY id_tarefa",
    "ii",
    $idProjeto,
    $idProjeto
));

foreach ($linhasTarefas as $linha) {
    $linha["responsaveis"] = [];
    $linha["subtarefas"] = [];
    $tarefas[$linha["id_tarefa"]] = $linha;
}

if (!empty($tarefas)) {
    // Subtarefas, indexadas pelo id dentro da própria tarefa
    $linhasSubtarefas = buscarTodos(executar(
        $conn,
        "SELECT s.*
         FROM subtarefas s
         INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
         WHERE t.id_projeto = ?
            OR t.id_subprojeto IN (
                SELECT id_subprojeto
                FROM subprojetos
                WHERE id_projeto = ?
            )
         ORDER BY s.id_subtarefa",
        "ii",
        $idProjeto,
        $idProjeto
    ));

    foreach ($linhasSubtarefas as $linha) {
        $linha["responsaveis"] = [];
        $tarefas[$linha["id_tarefa"]]["subtarefas"][$linha["id_subtarefa"]] = $linha;
    }

    // Responsáveis das subtarefas
    $linhasResponsaveisSub = buscarTodos(executar(
        $conn,
        "SELECT sr.id_subtarefa, sr.cod_pessoa, s.id_tarefa
         FROM subtarefas_responsaveis sr
         INNER JOIN subtarefas s ON s.id_subtarefa = sr.id_subtarefa
         INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
         WHERE t.id_projeto = ?
            OR t.id_subprojeto IN (
                SELECT id_subprojeto
                FROM subprojetos
                WHERE id_projeto = ?
            )",
        "ii",
        $idProjeto,
        $idProjeto
    ));

    foreach ($linhasResponsaveisSub as $linha) {
        $tarefas[$linha["id_tarefa"]]["subtarefas"][$linha["id_subtarefa"]]["responsaveis"][] =
            (int) $linha["cod_pessoa"];
    }

    // Responsáveis das tarefas
    $linhasResponsaveis = buscarTodos(executar(
        $conn,
        "SELECT tr.id_tarefa, tr.cod_pessoa
         FROM tarefas_responsaveis tr
         INNER JOIN tarefas t ON t.id_tarefa = tr.id_tarefa
         WHERE t.id_projeto = ?
            OR t.id_subprojeto IN (
                SELECT id_subprojeto
                FROM subprojetos
                WHERE id_projeto = ?
            )",
        "ii",
        $idProjeto,
        $idProjeto
    ));

    foreach ($linhasResponsaveis as $linha) {
        $tarefas[$linha["id_tarefa"]]["responsaveis"][] = (int) $linha["cod_pessoa"];
    }
}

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
    <title>Edição de projeto | CUSTOM</title>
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

    <main class="form-page">
        <button type="button" onclick="confirmarSaida(() => { location.href = 'projetos.php'; })" class="voltar">
            &larr; Voltar para projetos
        </button>

        <div class="page-head">
            <div>
                <h1>Editar projeto</h1>
                <p>Preencha os dados do projeto, suas tarefas e subtarefas.</p>
            </div>
        </div>

        <form class="form-card" action="<?= h($_SERVER["PHP_SELF"]) ?>" method="post" novalidate>

            <input type="hidden" name="id_projeto" value="<?= $idProjeto ?>">

            <label class="campo campo-full">Nome do projeto
                <input type="text" name="nome" value="<?= h($projeto["nome"]) ?>" maxlength="200" required>
            </label>

            <label class="campo">Data de início
                <input type="date" name="data_inicio" id="data_inicio" value="<?= h($projeto["data_inicio"]) ?>"
                    required>
            </label>

            <label class="campo">Prazo de entrega
                <input type="date" name="data_prazo" id="data_prazo" value="<?= h($projeto["data_prazo"]) ?>" required>
            </label>

            <label class="campo">Crítica
                <select name="critica" required>
                    <option value="baixa" <?= $projeto["critica"] === "baixa" ? "selected" : "" ?>>Baixa</option>
                    <option value="media" <?= $projeto["critica"] === "media" ? "selected" : "" ?>>Média</option>
                    <option value="alta" <?= $projeto["critica"] === "alta" ? "selected" : "" ?>>Alta</option>
                </select>
            </label>
            <label class="campo campo-full">
                <input type="checkbox" name="nao_viavel" value="1"
                    <?= $projeto["status"] === "nao_viavel" ? "checked" : "" ?>>
                Projeto não viável
            </label>

            <fieldset class="campo campo-full">
                <legend>Organização do projeto</legend>

                <label>
                    <input type="radio" name="tem_subprojetos" value="0" <?= empty($subprojetos) ? "checked" : "" ?>>
                    Não possui subprojetos (tarefas diretamente no projeto)
                </label>

                <label>
                    <input type="radio" name="tem_subprojetos" value="1" <?= !empty($subprojetos) ? "checked" : "" ?>>
                    Sim, possui subprojetos
                </label>
            </fieldset>

            <section class="campo-full" id="area-subprojetos" <?= empty($subprojetos) ? 'hidden' : '' ?>>
                <div class="tarefas-cabecalho">
                    <div>
                        <h2>Subprojetos</h2>
                        <p>Edite os subprojetos e organize as tarefas de cada um.</p>
                    </div>
                    <button type="button" class="btn-sec" id="adicionarSubprojeto">+ Adicionar subprojeto</button>
                </div>
                <div id="lista-subprojetos">
                    <?php foreach ($subprojetos as $indiceSubprojeto => $subprojeto): ?>
                    <fieldset class="subprojeto-form campo-full" data-indice="<?= $indiceSubprojeto ?>"
                        data-id-subprojeto="<?= (int) $subprojeto['id_subprojeto'] ?>">
                        <legend>Subprojeto</legend>
                        <button type="button" class="btn-sec alternar-subprojeto" aria-expanded="true">Recolher
                            subprojeto</button>
                        <div class="subprojeto-conteudo">
                            <input type="hidden" name="subprojetos[<?= $indiceSubprojeto ?>][id_subprojeto]"
                                value="<?= (int) $subprojeto['id_subprojeto'] ?>">
                            <button type="button" class="remover-tarefa remover-subprojeto">Excluir subprojeto</button>
                            <label class="campo campo-full">Nome do subprojeto
                                <input type="text" name="subprojetos[<?= $indiceSubprojeto ?>][nome]"
                                    value="<?= h($subprojeto['nome']) ?>" maxlength="200" required>
                            </label>
                            <label class="campo campo-full">Descrição (opcional)
                                <textarea name="subprojetos[<?= $indiceSubprojeto ?>][descricao]" rows="2"
                                    maxlength="1000"><?= h($subprojeto['descricao'] ?? '') ?></textarea>
                            </label>
                            <label class="campo">Prazo do subprojeto
                                <input type="date" name="subprojetos[<?= $indiceSubprojeto ?>][data_prazo]"
                                    class="prazo-subprojeto" value="<?= h($subprojeto['data_prazo'] ?? '') ?>">
                            </label>
                            <label class="campo">Status
                                <select name="subprojetos[<?= $indiceSubprojeto ?>][status]">
                                    <?php opcoesStatus($subprojeto['status']); ?>
                                </select>
                            </label>
                            <label class="campo campo-full">
                                <input type="checkbox" name="subprojetos[<?= $indiceSubprojeto ?>][pausado]" value="1"
                                    <?= (int) $subprojeto["ativo"] === 0 ? "checked" : "" ?>>
                                Pausar subprojeto
                            </label>
                            <div class="campo-full">
                                <div class="tarefas-cabecalho"><strong>Tarefas do subprojeto</strong><button
                                        type="button" class="btn-sec adicionar-tarefa-subprojeto">+ Adicionar
                                        tarefa</button></div>
                                <div class="lista-tarefas-subprojeto"></div>
                            </div>
                        </div>
                    </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- ===== TAREFAS DO PROJETO ===== -->
            <!-- O PHP lista aqui todas as tarefas; o JavaScript leva as de subprojeto para o bloco certo. -->
            <section class="campo-full tarefas-iniciais" id="area-tarefas-diretas"
                <?= !empty($subprojetos) ? 'hidden' : '' ?>>
                <div class="tarefas-cabecalho">
                    <div>
                        <h2>Tarefas do projeto</h2>
                        <p>Edite as tarefas existentes ou adicione novas atividades.</p>
                    </div>

                    <button type="button" class="btn-sec" id="botaoAdicionarTarefa">
                        + Adicionar tarefa
                    </button>
                </div>

                <div id="lista-tarefas">
                    <?php $indice = 0; ?>

                    <?php foreach ($tarefas as $tarefa): ?>
                    <fieldset class="tarefa-form" data-indice="<?= $indice ?>"
                        data-id-subprojeto="<?= (int) ($tarefa["id_subprojeto"] ?? 0) ?>">
                        <legend>Tarefa <?= $indice + 1 ?></legend>

                        <input type="hidden" name="tarefas[<?= $indice ?>][id_tarefa]"
                            value="<?= (int) $tarefa["id_tarefa"] ?>">

                        <button type="button" class="remover-tarefa">Excluir tarefa</button>

                        <label class="campo campo-full">Nome da tarefa
                            <input type="text" name="tarefas[<?= $indice ?>][nome]" value="<?= h($tarefa["nome"]) ?>"
                                maxlength="200">
                        </label>

                        <label class="campo campo-full">Descrição
                            <textarea name="tarefas[<?= $indice ?>][descricao]" rows="3"
                                maxlength="1000"><?= h($tarefa["descricao"]) ?></textarea>
                        </label>

                        <label class="campo campo-full">Caminho do arquivo
                            <input type="text" name="tarefas[<?= $indice ?>][caminho_arquivo]"
                                value="<?= h($tarefa["caminho_arquivo"] ?? "") ?>" maxlength="500"
                                placeholder="Ex.: \\SERVIDOR\Projetos\contrato.pdf">
                        </label>

                        <label class="campo">Prazo da tarefa
                            <input type="date" name="tarefas[<?= $indice ?>][data_prazo]" class="prazo-tarefa"
                                value="<?= h($tarefa["data_prazo"]) ?>">
                        </label>

                        <label class="campo">Status
                            <select name="tarefas[<?= $indice ?>][status]">
                                <?php opcoesStatus($tarefa["status"]); ?>
                            </select>
                        </label>

                        <fieldset class="campo campo-full responsaveis">
                            <legend>Responsáveis</legend>

                            <div class="chips">
                                <?php chipsResponsaveis(
                                    $pessoas,
                                    "tarefas[$indice][responsaveis][]",
                                    $tarefa["responsaveis"]
                                ); ?>
                            </div>
                        </fieldset>

                        <!-- ===== SUBTAREFAS DA TAREFA ===== -->
                        <section class="campo-full subtarefas-container">
                            <div class="subtarefas-cabecalho">
                                <strong>Subtarefas</strong>
                                <button type="button" class="btn-sec adicionar-subtarefa">
                                    + Adicionar subtarefa
                                </button>
                            </div>

                            <div class="lista-subtarefas" data-proximo-indice="<?= count($tarefa["subtarefas"]) ?>">
                                <?php $indiceSubtarefa = 0; ?>

                                <?php foreach ($tarefa["subtarefas"] as $subtarefa): ?>
                                <?php $prefixo = "tarefas[$indice][subtarefas][$indiceSubtarefa]"; ?>
                                <fieldset class="subtarefa-form">
                                    <legend>Subtarefa <?= $indiceSubtarefa + 1 ?></legend>

                                    <input type="hidden" name="<?= $prefixo ?>[id_subtarefa]"
                                        value="<?= (int) $subtarefa["id_subtarefa"] ?>">

                                    <button type="button" class="remover-subtarefa">Excluir subtarefa</button>

                                    <label class="campo campo-full">Nome da subtarefa
                                        <input type="text" name="<?= $prefixo ?>[nome]"
                                            value="<?= h($subtarefa["nome"]) ?>" maxlength="200">
                                    </label>

                                    <label class="campo campo-full">Descrição
                                        <textarea name="<?= $prefixo ?>[descricao]" rows="2"
                                            maxlength="1000"><?= h($subtarefa["descricao"]) ?></textarea>
                                    </label>

                                    <label class="campo campo-full">Caminho do arquivo
                                        <input type="text" name="<?= $prefixo ?>[caminho_arquivo]"
                                            value="<?= h($subtarefa["caminho_arquivo"] ?? "") ?>" maxlength="500"
                                            placeholder="Ex.: \\SERVIDOR\Projetos\contrato.pdf">
                                    </label>

                                    <label class="campo">Prazo da subtarefa
                                        <input type="date" class="prazo-subtarefa" name="<?= $prefixo ?>[data_prazo]"
                                            value="<?= h($subtarefa["data_prazo"]) ?>">
                                    </label>

                                    <label class="campo">Status
                                        <select name="<?= $prefixo ?>[status]">
                                            <?php opcoesStatus($subtarefa["status"]); ?>
                                        </select>
                                    </label>

                                    <fieldset class="campo campo-full responsaveis">
                                        <legend>Responsáveis</legend>

                                        <div class="chips">
                                            <?php chipsResponsaveis(
                                                $pessoas,
                                                $prefixo . "[responsaveis][]",
                                                $subtarefa["responsaveis"]
                                            ); ?>
                                        </div>
                                    </fieldset>
                                </fieldset>
                                <?php $indiceSubtarefa++; ?>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    </fieldset>

                    <?php $indice++; ?>
                    <?php endforeach; ?>
                </div>

                <p class="tarefas-nota">
                    Você pode adicionar novas tarefas ou excluir as existentes.
                </p>
            </section>

            <div class="form-acoes campo-full">
                <button type="button" onclick="confirmarSaida(() => { location.href = 'projetos.php'; })"
                    class="btn-sec">
                    Cancelar
                </button>

                <button type="submit" class="btn">
                    Salvar alterações
                </button>
            </div>
        </form>

        <!-- Modal para exibir mensagens de erro -->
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

    <!-- Popup de confirmação ao sair (mesmo formato da página de criação) -->
    <dialog id="modalConfirmarSaida" class="popup">
        <h2>Tem certeza que deseja sair sem salvar?</h2>
        <p>As alterações feitas serão perdidas.</p>

        <div class="form-acoes">
            <button type="button" class="btn" id="continuarEditando">Continuar editando</button>
            <button type="button" class="btn btn-delete" id="sairSemSalvar">Sair sem salvar</button>
        </div>
    </dialog>

    <script src="js/projeto_comum.js"></script>
    <script src="js/validacao_projeto.js"></script>
    <script>
    iniciarFormularioProjeto({
        editando: true,
        pessoas: <?= json_encode($pessoas, JSON_SEGURO) ?>,
        rotulosStatus: <?= json_encode(ROTULOS_STATUS, JSON_SEGURO) ?>,
        // Os próximos índices começam depois dos itens carregados do banco
        proximoIndiceTarefa: <?= $indice ?>,
        proximoIndiceSubprojeto: <?= count($subprojetos) ?>,
        aoSalvar: () => {
            // location.replace evita que o "Voltar" do navegador reabra o formulário
            location.replace('projetos.php?salvo=1');
        }
    });
    </script>
</body>

</html>