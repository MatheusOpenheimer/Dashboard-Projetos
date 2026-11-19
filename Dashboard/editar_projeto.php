<?php
require "conexao.php";

// Recupera e valida o ID do projeto
$re = $_GET["id"]?? $_POST["id_projeto"] ?? "ERRO";

// ===== SALVAR ALTERAÇÕES =====
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = filter_input(INPUT_POST, "id_projeto", FILTER_VALIDATE_INT);

    if (!$id) {
        die("Projeto inválido.");
    }

    $nome = trim($_POST["nome"] ?? "");
    $data_inicio = $_POST["data_inicio"] ?? "";
    $data_prazo = $_POST["data_prazo"] ?? "";
    $status = $_POST["status"] ?? "";
    $critica = $_POST["critica"] ?? "";
    $tarefasPost = $_POST["tarefas"] ?? [];

    if ($nome === "" || $data_inicio === "" || $data_prazo === "") {
        die("Preencha os campos obrigatórios do projeto.");
    }

    mysqli_begin_transaction($conn);

    try {
        // Atualiza os dados do projeto
        $sqlProjeto = "UPDATE projetos
                    SET data_inicio = ?, data_prazo = ?, nome = ?,
                        critica = ?
                    WHERE id_projeto = ?";

        $stmtProjeto = mysqli_prepare($conn, $sqlProjeto);
        mysqli_stmt_bind_param(
            $stmtProjeto,
            "ssssi",
            $data_inicio,
            $data_prazo,
            $nome,
            $critica,
            $id
        );
        mysqli_stmt_execute($stmtProjeto);

        // Percorre as tarefas enviadas pelo formulário
        foreach ($tarefasPost as $tarefa) {
            $id_tarefa = (int) ($tarefa["id_tarefa"] ?? 0);

            // Se a tarefa foi marcada para exclusão
            if (!empty($tarefa["excluir"]) && $id_tarefa > 0) {
                // Remove os vínculos com os responsáveis
                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM tarefas_responsaveis
                     WHERE id_tarefa = ?"
                );
                mysqli_stmt_bind_param($stmt, "i", $id_tarefa);
                mysqli_stmt_execute($stmt);

                // Remove as subtarefas vinculadas
                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM subtarefas
                     WHERE id_tarefa = ?"
                );
                mysqli_stmt_bind_param($stmt, "i", $id_tarefa);
                mysqli_stmt_execute($stmt);

                // Remove a tarefa
                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM tarefas
                     WHERE id_tarefa = ? AND id_projeto = ?"
                );
                mysqli_stmt_bind_param($stmt, "ii", $id_tarefa, $id);
                mysqli_stmt_execute($stmt);

                continue;
            }

            $nome_tarefa = trim($tarefa["nome"] ?? "");
            $descricao = trim($tarefa["descricao"] ?? "");
            $prazo_tarefa = $tarefa["data_prazo"] ?? "";
            $status_tarefa = $tarefa["status"] ?? "pendente";
            $caminho_arquivo = trim($tarefa["caminho_arquivo"] ?? "");

            // Ignora tarefas novas que foram deixadas vazias
            if ($nome_tarefa === "" && $id_tarefa === 0) {
                continue;
            }

            if ($nome_tarefa === "" || $prazo_tarefa === "") {
                throw new Exception("Preencha o nome e o prazo de todas as tarefas.");
            }
            // Verifica se existem subtarefas válidas.
            $possuiSubtarefas = false;

            $subtarefasPost = $tarefa["subtarefas"] ?? [];

            foreach ($subtarefasPost as $subtarefa) {
                $nome_subtarefa = trim($subtarefa["nome"] ?? "");
                $prazo_subtarefa = $subtarefa["data_prazo"] ?? "";

                if (
                    $nome_subtarefa !== "" &&
                    $prazo_subtarefa !== "" &&
                    empty($subtarefa["excluir"])
                ) {
                    $possuiSubtarefas = true;
                    break;
                }
            }

            // Se não houver subtarefas, exige responsável na tarefa.
            $responsaveis = $tarefa["responsaveis"] ?? [];

            if (
                !$possuiSubtarefas &&
                (!is_array($responsaveis) || count($responsaveis) === 0)
            ) {
                throw new Exception("A tarefa '$nome_tarefa' precisa ter pelo menos um responsável.");
            }

            // Atualiza uma tarefa que já existe
            if ($id_tarefa > 0) {
                $sqlTarefa = "UPDATE tarefas
                SET nome = ?, descricao = ?,
                    data_prazo = ?, status = ?, caminho_arquivo = ?
                WHERE id_tarefa = ? AND id_projeto = ?";

                $stmtTarefa = mysqli_prepare($conn, $sqlTarefa);
                mysqli_stmt_bind_param(
                    $stmtTarefa,
                    "sssssii",
                    $nome_tarefa,
                    $descricao,
                    $prazo_tarefa,
                    $status_tarefa,
                    $caminho_arquivo,
                    $id_tarefa,
                    $id
                );
                mysqli_stmt_execute($stmtTarefa);

                // Remove os responsáveis anteriores para gravar a seleção atual
                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM tarefas_responsaveis WHERE id_tarefa = ?"
                );
                mysqli_stmt_bind_param($stmt, "i", $id_tarefa);
                mysqli_stmt_execute($stmt);
            } else {
                // Cria uma tarefa nova
                $data_criacao = date("Y-m-d");

                $sqlTarefa = "INSERT INTO tarefas
                (id_projeto, nome, descricao, data_prazo, status, data_criacao, caminho_arquivo)
                VALUES (?, ?, ?, ?, ?, ?, ?)";

                $stmtTarefa = mysqli_prepare($conn, $sqlTarefa);
                mysqli_stmt_bind_param(
                    $stmtTarefa,
                    "issssss",
                    $id,
                    $nome_tarefa,
                    $descricao,
                    $prazo_tarefa,
                    $status_tarefa,
                    $data_criacao,
                    $caminho_arquivo
                );
                mysqli_stmt_execute($stmtTarefa);

                $id_tarefa = mysqli_insert_id($conn);
            }

            foreach ($responsaveis as $cod_pessoa) {
                $cod_pessoa = (int) $cod_pessoa;

                if ($cod_pessoa <= 0) {
                    continue;
                }

                $stmtResponsavel = mysqli_prepare(
                    $conn,
                    "INSERT INTO tarefas_responsaveis (id_tarefa, cod_pessoa)
                     VALUES (?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmtResponsavel,
                    "ii",
                    $id_tarefa,
                    $cod_pessoa
                );
                mysqli_stmt_execute($stmtResponsavel);
            }

            
            // ===== SALVAR SUBTAREFAS DA TAREFA =====
            $subtarefasPost = $tarefa["subtarefas"] ?? [];

            foreach ($subtarefasPost as $subtarefa) {
                $id_subtarefa = (int) ($subtarefa["id_subtarefa"] ?? 0);

                // Exclui uma subtarefa existente
                if (!empty($subtarefa["excluir"]) && $id_subtarefa > 0) {
                    $stmtSubtarefa = mysqli_prepare(
                        $conn,
                        "DELETE FROM subtarefas
                        WHERE id_subtarefa = ? AND id_tarefa = ?"
                    );
                    mysqli_stmt_bind_param($stmtSubtarefa, "ii", $id_subtarefa, $id_tarefa);
                    mysqli_stmt_execute($stmtSubtarefa);
                    continue;
                }

                $nome_subtarefa = trim($subtarefa["nome"] ?? "");
                $descricao_subtarefa = trim($subtarefa["descricao"] ?? "");
                $prazo_subtarefa = $subtarefa["data_prazo"] ?? "";
                $status_subtarefa = $subtarefa["status"] ?? "pendente";
                $caminho_arquivo_subtarefa = trim($subtarefa["caminho_arquivo"] ?? "");

                // Ignora subtarefas novas deixadas vazias
                if ($nome_subtarefa === "" && $id_subtarefa === 0) {
                    continue;
                }

                if ($nome_subtarefa === "" || $prazo_subtarefa === "") {
                    throw new Exception("Preencha o nome e o prazo de todas as subtarefas.");
                }
                // Verifica se a subtarefa possui pelo menos um responsável.
                $responsaveisSubtarefa = $subtarefa["responsaveis"] ?? [];

                if (!is_array($responsaveisSubtarefa) || count($responsaveisSubtarefa) === 0) {
                    throw new Exception("A subtarefa '$nome_subtarefa' precisa ter pelo menos um responsável.");
                }

                if ($id_subtarefa > 0) {
                    // Atualiza uma subtarefa existente pertencente à tarefa
                    $sqlSubtarefa = "UPDATE subtarefas
                    SET nome = ?, descricao = ?, data_prazo = ?,
                        status = ?, caminho_arquivo = ?
                    WHERE id_subtarefa = ? AND id_tarefa = ?";

                    $stmtSubtarefa = mysqli_prepare($conn, $sqlSubtarefa);
                    mysqli_stmt_bind_param(
                        $stmtSubtarefa,
                        "sssssii",
                        $nome_subtarefa,
                        $descricao_subtarefa,
                        $prazo_subtarefa,
                        $status_subtarefa,
                        $caminho_arquivo_subtarefa,
                        $id_subtarefa,
                        $id_tarefa
                    );
                    mysqli_stmt_execute($stmtSubtarefa);
                } else {
                    // Cadastra uma nova subtarefa dentro da tarefa atual
                    $data_criacao_subtarefa = date("Y-m-d");

                    $sqlSubtarefa = "INSERT INTO subtarefas
                    (id_tarefa, nome, descricao, data_prazo, status, data_criacao, caminho_arquivo)
                    VALUES (?, ?, ?, ?, ?, ?, ?)";

                    $stmtSubtarefa = mysqli_prepare($conn, $sqlSubtarefa);
                    mysqli_stmt_bind_param(
                        $stmtSubtarefa,
                        "issssss",
                        $id_tarefa,
                        $nome_subtarefa,
                        $descricao_subtarefa,
                        $prazo_subtarefa,
                        $status_subtarefa,
                        $data_criacao_subtarefa,
                        $caminho_arquivo_subtarefa
                    );
                    mysqli_stmt_execute($stmtSubtarefa);
                    $id_subtarefa = mysqli_insert_id($conn);
                }

                // Remove os responsáveis anteriores para gravar a seleção atual
                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM subtarefas_responsaveis WHERE id_subtarefa = ?"
                );
                mysqli_stmt_bind_param($stmt, "i", $id_subtarefa);
                mysqli_stmt_execute($stmt);


                foreach ($responsaveisSubtarefa as $cod_pessoa) {
                    $cod_pessoa = (int) $cod_pessoa;

                    if ($cod_pessoa <= 0) {
                        continue;
                    }

                    $stmtResponsavelSubtarefa = mysqli_prepare(
                        $conn,
                        "INSERT INTO subtarefas_responsaveis (id_subtarefa, cod_pessoa)
                        VALUES (?, ?)"
                    );

                    mysqli_stmt_bind_param(
                        $stmtResponsavelSubtarefa,
                        "ii",
                        $id_subtarefa,
                        $cod_pessoa
                    );
                    mysqli_stmt_execute($stmtResponsavelSubtarefa);
                }
            }

            // ===== ATUALIZAR STATUS AUTOMÁTICO DA TAREFA =====
            $sqlStatusTarefa = "
                SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'concluido' THEN 1 ELSE 0 END) AS concluidas,
                    SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) AS pendentes
                FROM subtarefas
                WHERE id_tarefa = ?
            ";

            $stmtStatusTarefa = mysqli_prepare($conn, $sqlStatusTarefa);
            mysqli_stmt_bind_param($stmtStatusTarefa, "i", $id_tarefa);
            mysqli_stmt_execute($stmtStatusTarefa);

            $resultadoStatusTarefa = mysqli_stmt_get_result($stmtStatusTarefa);
            $dadosStatusTarefa = mysqli_fetch_assoc($resultadoStatusTarefa);

            // Se houver subtarefas, o status da tarefa será automático.
            if ($dadosStatusTarefa["total"] > 0) {

                if ($dadosStatusTarefa["concluidas"] == $dadosStatusTarefa["total"]) {
                    $novoStatusTarefa = "concluido";

                } elseif ($dadosStatusTarefa["pendentes"] == $dadosStatusTarefa["total"]) {
                    $novoStatusTarefa = "pendente";

                } else {
                    $novoStatusTarefa = "andamento";
                }

                $stmtAtualizarTarefa = mysqli_prepare(
                    $conn,
                    "UPDATE tarefas SET status = ? WHERE id_tarefa = ?"
                );

                mysqli_stmt_bind_param(
                    $stmtAtualizarTarefa,
                    "si",
                    $novoStatusTarefa,
                    $id_tarefa
                );

                mysqli_stmt_execute($stmtAtualizarTarefa);
            }

        }
        
        // ===== ATUALIZAR STATUS AUTOMÁTICO DO PROJETO =====
        $sqlStatus = "
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'concluido' THEN 1 ELSE 0 END) AS concluidas,
                SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) AS pendentes
            FROM (
                SELECT status
                FROM tarefas
                WHERE id_projeto = ?

                UNION ALL

                SELECT s.status
                FROM subtarefas s
                INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
                WHERE t.id_projeto = ?
            ) AS atividades
        ";

        $stmtStatus = mysqli_prepare($conn, $sqlStatus);
        mysqli_stmt_bind_param($stmtStatus, "ii", $id, $id);
        mysqli_stmt_execute($stmtStatus);

        $resultadoStatus = mysqli_stmt_get_result($stmtStatus);
        $dadosStatus = mysqli_fetch_assoc($resultadoStatus);

        if ($dadosStatus["total"] == 0 || $dadosStatus["pendentes"] == $dadosStatus["total"]) {
            $novoStatus = "pendente";
        } elseif ($dadosStatus["concluidas"] == $dadosStatus["total"]) {
            $novoStatus = "concluido";
        } else {
            $novoStatus = "andamento";
        }

        $stmtAtualizarStatus = mysqli_prepare(
            $conn,
            "UPDATE projetos SET status = ? WHERE id_projeto = ?"
        );

        mysqli_stmt_bind_param($stmtAtualizarStatus, "si", $novoStatus, $id);
        mysqli_stmt_execute($stmtAtualizarStatus);
        mysqli_commit($conn);

        header("Location: projetos.php?salvo=1");
        exit;
    } catch (Throwable $erro) {
        mysqli_rollback($conn);
        die("Não foi possível salvar as alterações: " . htmlspecialchars($erro->getMessage()));
    }
}

// ===== BUSCAR DADOS DO PROJETO =====
$stmtProjeto = mysqli_prepare(
    $conn,
    "SELECT * FROM projetos WHERE id_projeto = ?"
);
mysqli_stmt_bind_param($stmtProjeto, "i", $re);
mysqli_stmt_execute($stmtProjeto);

$resultadoProjeto = mysqli_stmt_get_result($stmtProjeto);
$projeto = mysqli_fetch_assoc($resultadoProjeto);

if (!$projeto) {
    die("Projeto não encontrado.");
}

// ===== BUSCAR PESSOAS =====
$sqlPessoas = "SELECT cod_pessoa, nome FROM pessoas ORDER BY nome";
$resultadoPessoas = mysqli_query($conn, $sqlPessoas);

$pessoas = [];

while ($pessoa = mysqli_fetch_assoc($resultadoPessoas)) {
    $pessoas[] = $pessoa;
}

// ===== BUSCAR TAREFAS DO PROJETO =====
$stmtTarefas = mysqli_prepare(
    $conn,
    "SELECT * FROM tarefas WHERE id_projeto = ? ORDER BY id_tarefa"
);
mysqli_stmt_bind_param($stmtTarefas, "i", $re);
mysqli_stmt_execute($stmtTarefas);

$resultadoTarefas = mysqli_stmt_get_result($stmtTarefas);
$tarefas = [];

while ($tarefa = mysqli_fetch_assoc($resultadoTarefas)) {
    $tarefa["responsaveis"] = [];
    $tarefa["subtarefas"] = [];
    $tarefas[$tarefa["id_tarefa"]] = $tarefa;
}


// ===== BUSCAR SUBTAREFAS DAS TAREFAS =====
$indiceSubtarefas = [];

if (!empty($tarefas)) {
    $sqlSubtarefas = "
        SELECT s.*
        FROM subtarefas s
        INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
        WHERE t.id_projeto = ?
        ORDER BY s.id_subtarefa
    ";

    $stmtSubtarefas = mysqli_prepare($conn, $sqlSubtarefas);
    mysqli_stmt_bind_param($stmtSubtarefas, "i", $re);
    mysqli_stmt_execute($stmtSubtarefas);
    $resultadoSubtarefas = mysqli_stmt_get_result($stmtSubtarefas);

    while ($subtarefa = mysqli_fetch_assoc($resultadoSubtarefas)) {
        // Inicializa a lista de responsáveis da subtarefa
        $subtarefa["responsaveis"] = [];

        $id_tarefa_sub = $subtarefa["id_tarefa"];
        $id_subtarefa = $subtarefa["id_subtarefa"];

        $tarefas[$id_tarefa_sub]["subtarefas"][] = $subtarefa;

        // Guarda a posição da subtarefa para localizar seus responsáveis
        $indiceSubtarefas[$id_subtarefa] = [
            "id_tarefa" => $id_tarefa_sub,
            "indice" => array_key_last($tarefas[$id_tarefa_sub]["subtarefas"])
        ];
    }
}

// ===== BUSCAR RESPONSÁVEIS DAS SUBTAREFAS =====
if (!empty($indiceSubtarefas)) {
    $sqlResponsaveisSub = "
        SELECT sr.id_subtarefa, sr.cod_pessoa
        FROM subtarefas_responsaveis sr
        INNER JOIN subtarefas s ON s.id_subtarefa = sr.id_subtarefa
        INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
        WHERE t.id_projeto = ?
    ";

    $stmtResponsaveisSub = mysqli_prepare($conn, $sqlResponsaveisSub);
    mysqli_stmt_bind_param($stmtResponsaveisSub, "i", $re);
    mysqli_stmt_execute($stmtResponsaveisSub);

    $resultadoResponsaveisSub = mysqli_stmt_get_result($stmtResponsaveisSub);

    while ($responsavel = mysqli_fetch_assoc($resultadoResponsaveisSub)) {
        $id_subtarefa = $responsavel["id_subtarefa"];

        if (isset($indiceSubtarefas[$id_subtarefa])) {
            $id_tarefa_sub = $indiceSubtarefas[$id_subtarefa]["id_tarefa"];
            $indice = $indiceSubtarefas[$id_subtarefa]["indice"];

            $tarefas[$id_tarefa_sub]["subtarefas"][$indice]["responsaveis"][] =
                (int) $responsavel["cod_pessoa"];
        }
    }
}


// ===== BUSCAR RESPONSÁVEIS DAS TAREFAS =====
if (!empty($tarefas)) {
    $sqlResponsaveis = "
        SELECT tr.id_tarefa, tr.cod_pessoa
        FROM tarefas_responsaveis tr
        INNER JOIN tarefas t ON t.id_tarefa = tr.id_tarefa
        WHERE t.id_projeto = ?
    ";

    $stmtResponsaveis = mysqli_prepare($conn, $sqlResponsaveis);
    mysqli_stmt_bind_param($stmtResponsaveis, "i", $re);
    mysqli_stmt_execute($stmtResponsaveis);

    $resultadoResponsaveis = mysqli_stmt_get_result($stmtResponsaveis);

    while ($responsavel = mysqli_fetch_assoc($resultadoResponsaveis)) {
        $tarefas[$responsavel["id_tarefa"]]["responsaveis"][] =
            (int) $responsavel["cod_pessoa"];
    }
}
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
    <title>Edição de projeto | CUSTOM</title>
</head>

<body>
    <!-- ===== NAVBAR ===== -->
   <header class="navbar">
        <a href="index.php" class="brand"></a>

        <nav class="nav-links" aria-label="Principal">
            <a href="index.php" class="nav-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 11l9-8 9 8" />
                    <path d="M5 10v10h14V10" />
                </svg>
                Home
            </a>
            <a href="projetos.php" class="nav-btn active" aria-current="page">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
                </svg>
                Projetos
            </a>
        </nav>
    </header>

    <main class="form-page">
        <a href="index.php" class="voltar">&larr; Voltar para projetos</a>

        <div class="page-head">
            <div>
                <h1>Editar projeto</h1>
                <p>Preencha os dados do projeto, suas tarefas e subtarefas.</p>
            </div>
        </div>
        <form class="form-card" action="<?= htmlspecialchars($_SERVER["PHP_SELF"], ENT_QUOTES, "UTF-8") ?>"
            method="post">

            <input type="hidden" name="id_projeto" value="<?= (int) $re ?>">

            <label class="campo campo-full">Nome do projeto
                <input type="text" name="nome" value="<?= htmlspecialchars($projeto["nome"], ENT_QUOTES, "UTF-8") ?>"
                    maxlength="200" required>
            </label>

            <label class="campo">Data de início
                <input type="date" name="data_inicio" id="data_inicio"
                    value="<?= htmlspecialchars($projeto["data_inicio"]) ?>" required>
            </label>

            <label class="campo">Prazo de entrega
                <input type="date" name="data_prazo" id="data_prazo"
                    value="<?= htmlspecialchars($projeto["data_prazo"]) ?>" required>
            </label>


            <label class="campo">Crítica
                <select name="critica" required>
                    <option value="baixa" <?= $projeto["critica"] === "baixa" ? "selected" : "" ?>>Baixa</option>
                    <option value="media" <?= $projeto["critica"] === "media" ? "selected" : "" ?>>Média</option>
                    <option value="alta" <?= $projeto["critica"] === "alta" ? "selected" : "" ?>>Alta</option>
                </select>
            </label>

            <!-- ===== TAREFAS DO PROJETO ===== -->
            <section class="campo-full tarefas-iniciais">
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

                    <fieldset class="tarefa-form" data-indice="<?= $indice ?>">
                        <legend>Tarefa <?= $indice + 1 ?></legend>

                        <input type="hidden" name="tarefas[<?= $indice ?>][id_tarefa]"
                            value="<?= (int) $tarefa["id_tarefa"] ?>">

                        <button type="button" class="remover-tarefa">
                            Excluir tarefa
                        </button>

                        <label class="campo campo-full">Nome da tarefa
                            <input type="text" name="tarefas[<?= $indice ?>][nome]"
                                value="<?= htmlspecialchars($tarefa["nome"], ENT_QUOTES, "UTF-8") ?>" maxlength="200">
                        </label>

                        <label class="campo campo-full">Descrição
                            <textarea name="tarefas[<?= $indice ?>][descricao]" rows="3"
                                maxlength="1000"><?= htmlspecialchars($tarefa["descricao"], ENT_QUOTES, "UTF-8") ?></textarea>
                        </label>

                        <label class="campo campo-full">Caminho do arquivo
                            <input type="text" name="tarefas[<?= $indice ?>][caminho_arquivo]"
                                value="<?= htmlspecialchars($tarefa["caminho_arquivo"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                                maxlength="500" placeholder="Ex.: \\SERVIDOR\Projetos\contrato.pdf">
                        </label>

                        <label class="campo">Prazo da tarefa
                            <input type="date" name="tarefas[<?= $indice ?>][data_prazo]" class="prazo-tarefa"
                                value="<?= htmlspecialchars($tarefa["data_prazo"]) ?>">
                        </label>

                        <label class="campo">Status
                            <select name="tarefas[<?= $indice ?>][status]">
                                <option value="pendente" <?= $tarefa["status"] === "pendente" ? "selected" : "" ?>>
                                    Pendente</option>
                                <option value="andamento" <?= $tarefa["status"] === "andamento" ? "selected" : "" ?>>Em
                                    andamento</option>
                                <option value="concluido" <?= $tarefa["status"] === "concluido" ? "selected" : "" ?>>
                                    Concluído</option>
                            </select>
                        </label>

                        <fieldset class="campo campo-full responsaveis">
                            <legend>Responsáveis</legend>

                            <div class="chips">
                                <?php foreach ($pessoas as $pessoa): ?>
                                <label class="chip">
                                    <input type="checkbox" name="tarefas[<?= $indice ?>][responsaveis][]"
                                        value="<?= (int) $pessoa["cod_pessoa"] ?>"
                                        <?= in_array((int) $pessoa["cod_pessoa"], $tarefa["responsaveis"], true) ? "checked" : "" ?>>

                                    <span><?= htmlspecialchars($pessoa["nome"], ENT_QUOTES, "UTF-8") ?></span>
                                </label>
                                <?php endforeach; ?>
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
                                <fieldset class="subtarefa-form">
                                    <legend>Subtarefa <?= $indiceSubtarefa + 1 ?></legend>

                                    <input type="hidden"
                                        name="tarefas[<?= $indice ?>][subtarefas][<?= $indiceSubtarefa ?>][id_subtarefa]"
                                        value="<?= (int) $subtarefa["id_subtarefa"] ?>">

                                    <button type="button" class="remover-subtarefa">
                                        Excluir subtarefa
                                    </button>

                                    <label class="campo campo-full">Nome da subtarefa
                                        <input type="text"
                                            name="tarefas[<?= $indice ?>][subtarefas][<?= $indiceSubtarefa ?>][nome]"
                                            value="<?= htmlspecialchars($subtarefa["nome"], ENT_QUOTES, "UTF-8") ?>"
                                            maxlength="200">
                                    </label>

                                    <label class="campo campo-full">Descrição
                                        <textarea
                                            name="tarefas[<?= $indice ?>][subtarefas][<?= $indiceSubtarefa ?>][descricao]"
                                            rows="2"
                                            maxlength="1000"><?= htmlspecialchars($subtarefa["descricao"], ENT_QUOTES, "UTF-8") ?></textarea>
                                    </label>
                                    <label class="campo campo-full">Caminho do arquivo
                                        <input type="text"
                                            name="tarefas[<?= $indice ?>][subtarefas][<?= $indiceSubtarefa ?>][caminho_arquivo]"
                                            value="<?= htmlspecialchars($subtarefa["caminho_arquivo"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                                            maxlength="500" placeholder="Ex.: \\SERVIDOR\Projetos\contrato.pdf">
                                    </label>

                                    <label class="campo">Prazo da subtarefa
                                        <input type="date" class="prazo-subtarefa"
                                            name="tarefas[<?= $indice ?>][subtarefas][<?= $indiceSubtarefa ?>][data_prazo]"
                                            value="<?= htmlspecialchars($subtarefa["data_prazo"]) ?>">
                                    </label>

                                    <label class="campo">Status
                                        <select
                                            name="tarefas[<?= $indice ?>][subtarefas][<?= $indiceSubtarefa ?>][status]">
                                            <option value="pendente"
                                                <?= $subtarefa["status"] === "pendente" ? "selected" : "" ?>>Pendente
                                            </option>
                                            <option value="andamento"
                                                <?= $subtarefa["status"] === "andamento" ? "selected" : "" ?>>Em
                                                andamento</option>
                                            <option value="concluido"
                                                <?= $subtarefa["status"] === "concluido" ? "selected" : "" ?>>Concluído
                                            </option>
                                        </select>
                                    </label>
                                    <fieldset class="campo campo-full responsaveis">
                                        <legend>Responsáveis</legend>

                                        <div class="chips">
                                            <?php foreach ($pessoas as $pessoa): ?>
                                            <label class="chip">
                                                <input type="checkbox"
                                                    name="tarefas[<?= $indice ?>][subtarefas][<?= $indiceSubtarefa ?>][responsaveis][]"
                                                    value="<?= (int) $pessoa["cod_pessoa"] ?>" <?= in_array(
                                                                    (int) $pessoa["cod_pessoa"],
                                                                    $subtarefa["responsaveis"],
                                                                    true
                                                                ) ? "checked" : "" ?>>

                                                <span><?= htmlspecialchars($pessoa["nome"], ENT_QUOTES, "UTF-8") ?></span>
                                            </label>
                                            <?php endforeach; ?>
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
                <a href="projetos.php" class="btn-sec">Cancelar</a>
                <button type="submit" class="btn">Salvar alterações</button>
            </div>
        </form>
    </main>

    <script>
    const inicio = document.getElementById('data_inicio');
    const prazo = document.getElementById('data_prazo');
    const listaTarefas = document.getElementById('lista-tarefas');
    const botaoAdicionarTarefa = document.getElementById('botaoAdicionarTarefa');

    // O próximo índice começa depois das tarefas carregadas do banco.
    let proximoIndiceTarefa = <?= $indice ?>;

    // Pessoas disponíveis para atribuição
    const pessoas = <?= json_encode(
                            $pessoas,
                            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                        ) ?>;

    // Escapa os nomes para inserção segura no HTML
    function escaparHTML(texto) {
        return String(texto).replace(/[&<>"']/g, caractere => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        } [caractere]));
    }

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
        botao.textContent = '− Recolher';
        botao.setAttribute('aria-expanded', 'true');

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
        


    // ===== DATAS =====
    function ajustaPrazos() {
        prazo.min = inicio.value;

        document.querySelectorAll('.prazo-tarefa, .prazo-subtarefa').forEach(campo => {
            campo.min = inicio.value;
            campo.max = prazo.value || '';
        });
    }

    inicio.addEventListener('change', ajustaPrazos);
    prazo.addEventListener('change', ajustaPrazos);
    ajustaPrazos();

    // ===== TÍTULOS DAS TAREFAS =====
    function atualizaTitulosTarefas() {
        const tarefasVisiveis = listaTarefas.querySelectorAll(
            '.tarefa-form:not([hidden])'
        );

        tarefasVisiveis.forEach((tarefa, indice) => {
            tarefa.querySelector(':scope > legend').textContent = `Tarefa ${indice + 1}`;
        });

        listaTarefas.querySelectorAll('.lista-subtarefas').forEach(lista => {
            const subtarefasVisiveis = lista.querySelectorAll('.subtarefa-form:not([hidden])');
            subtarefasVisiveis.forEach((subtarefa, indice) => {
                subtarefa.querySelector(':scope > legend').textContent = `Subtarefa ${indice + 1}`;
            });
        });
    }

    // ===== ADICIONAR TAREFA =====
    botaoAdicionarTarefa.addEventListener('click', () => {
        const indice = proximoIndiceTarefa++;

        const tarefa = document.createElement('fieldset');
        tarefa.className = 'tarefa-form';
        tarefa.dataset.indice = indice;

        tarefa.innerHTML = `
        <legend>Tarefa</legend>

        <button type="button" class="remover-tarefa">
            Remover tarefa
        </button>

        <label class="campo campo-full">Nome da tarefa
            <input type="text"
                name="tarefas[${indice}][nome]"
                maxlength="200"
                placeholder="Ex.: Desenvolver a tela de login">
        </label>

        <label class="campo campo-full">Descrição
            <textarea name="tarefas[${indice}][descricao]"
                rows="3" maxlength="1000"
                placeholder="Descreva o que precisa ser feito"></textarea>
        </label>

        <label class="campo campo-full">Caminho do arquivo
        <input type="text"
            name="tarefas[${indice}][caminho_arquivo]"
            maxlength="500"
            placeholder="Ex.: \\\\SERVIDOR\\Projetos\\contrato.pdf">
        </label>

        <label class="campo">Prazo da tarefa
            <input type="date"
                name="tarefas[${indice}][data_prazo]"
                class="prazo-tarefa">
        </label>

        <label class="campo">Status
            <select name="tarefas[${indice}][status]">
                <option value="pendente" selected>Pendente</option>
                <option value="andamento">Em andamento</option>
                <option value="concluido">Concluído</option>
            </select>
        </label>

        <fieldset class="campo campo-full responsaveis">
            <legend>Responsáveis</legend>

            <div class="chips">
                ${pessoas.map(pessoa => `
                    <label class="chip">
                        <input type="checkbox"
                            name="tarefas[${indice}][responsaveis][]"
                            value="${Number(pessoa.cod_pessoa)}">

                        <span>${escaparHTML(pessoa.nome)}</span>
                    </label>
                `).join('')}
            </div>
        </fieldset>

        <section class="campo-full subtarefas-container">
            <div class="subtarefas-cabecalho">
                <strong>Subtarefas</strong>
                <button type="button" class="btn-sec adicionar-subtarefa">
                    + Adicionar subtarefa
                </button>
            </div>
            <div class="lista-subtarefas" data-proximo-indice="0"></div>
        </section>
    `;

        tornarMinimizavel(tarefa);
        listaTarefas.appendChild(tarefa);

        atualizaTitulosTarefas();
        ajustaPrazos();

        tarefa.querySelector('input[name$="[nome]"]').focus();
    });


    // ===== ADICIONAR SUBTAREFA =====
    listaTarefas.addEventListener('click', evento => {
        const botao = evento.target.closest('.adicionar-subtarefa');
        if (!botao) return;

        const tarefa = botao.closest('.tarefa-form');
        const listaSubtarefas = tarefa.querySelector('.lista-subtarefas');
        const indiceTarefa = tarefa.dataset.indice;
        const indiceSubtarefa = Number(listaSubtarefas.dataset.proximoIndice || 0);
        listaSubtarefas.dataset.proximoIndice = indiceSubtarefa + 1;

        const subtarefa = document.createElement('fieldset');
        subtarefa.className = 'subtarefa-form';
        subtarefa.innerHTML = `
                <legend>Subtarefa</legend>

                <button type="button" class="remover-subtarefa">Remover subtarefa</button>

                <label class="campo campo-full">Nome da subtarefa
                    <input type="text"
                        name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][nome]"
                        maxlength="200"
                        placeholder="Ex.: Criar estrutura do formulário">
                </label>

                <label class="campo campo-full">Descrição
                    <textarea
                        name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][descricao]"
                        rows="2" maxlength="1000"
                        placeholder="Descreva o que precisa ser feito"></textarea>
                </label>

                <label class="campo campo-full">Caminho do arquivo
                <input type="text"
                    name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][caminho_arquivo]"
                    maxlength="500"
                    placeholder="Ex.: \\\\SERVIDOR\\Projetos\\contrato.pdf">
                </label>

                <label class="campo">Prazo da subtarefa
                    <input type="date" class="prazo-subtarefa"
                        name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][data_prazo]">
                </label>

                <label class="campo">Status
                    <select name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][status]">
                        <option value="pendente" selected>Pendente</option>
                        <option value="andamento">Em andamento</option>
                        <option value="concluido">Concluído</option>
                    </select>
                </label>

                <fieldset class="campo campo-full responsaveis">
                    <legend>Responsáveis</legend>

                    <div class="chips">
                        ${pessoas.map(pessoa => `
                            <label class="chip">
                                <input type="checkbox"
                                    name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][responsaveis][]"
                                    value="${Number(pessoa.cod_pessoa)}">

                                <span>${escaparHTML(pessoa.nome)}</span>
                            </label>
                        `).join('')}
                    </div>
                </fieldset>
            `;

        tornarMinimizavel(subtarefa);
        listaSubtarefas.appendChild(subtarefa);
        atualizaTitulosTarefas();
        ajustaPrazos();
        subtarefa.querySelector('input[name$="[nome]"]').focus();
    });


    // ===== EXCLUIR SUBTAREFA =====
    listaTarefas.addEventListener('click', evento => {
        const botao = evento.target.closest('.remover-subtarefa');
        if (!botao) return;

        const subtarefa = botao.closest('.subtarefa-form');
        const idSubtarefa = subtarefa.querySelector('input[name$="[id_subtarefa]"]');

        if (idSubtarefa) {
            const campoExcluir = document.createElement('input');
            campoExcluir.type = 'hidden';
            campoExcluir.name = idSubtarefa.name.replace('[id_subtarefa]', '[excluir]');
            campoExcluir.value = '1';
            subtarefa.appendChild(campoExcluir);
            subtarefa.hidden = true;
        } else {
            subtarefa.remove();
        }

        atualizaTitulosTarefas();
    });

    // ===== EXCLUIR TAREFA =====
    listaTarefas.addEventListener('click', evento => {
        const botao = evento.target.closest('.remover-tarefa');

        if (!botao) return;

        const tarefa = botao.closest('.tarefa-form');

        // Tarefas que já existem no banco possuem id_tarefa.
        const idTarefa = tarefa.querySelector('input[name$="[id_tarefa]"]');

        if (idTarefa) {
            // Não remove do formulário: informa ao PHP que deve excluir do banco.
            const campoExcluir = document.createElement('input');
            campoExcluir.type = 'hidden';
            campoExcluir.name = idTarefa.name.replace('[id_tarefa]', '[excluir]');
            campoExcluir.value = '1';

            tarefa.appendChild(campoExcluir);
            tarefa.hidden = true;
        } else {
            // Tarefa nova: pode ser removida diretamente do formulário.
            tarefa.remove();
        }

        atualizaTitulosTarefas();
    });

    // Habilita recolhimento nas tarefas e subtarefas já cadastradas.
listaTarefas.querySelectorAll('.tarefa-form').forEach(tarefa => {
    tornarMinimizavel(tarefa);

    tarefa.querySelectorAll('.subtarefa-form').forEach(subtarefa => {
        tornarMinimizavel(subtarefa);
    });
});

atualizaTitulosTarefas();
    </script>
</body>

</html>
</body>

</html>