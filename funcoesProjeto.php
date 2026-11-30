<?php
/* ==========================================================
   funcoes_projeto.php
   Funções compartilhadas por criar_projeto.php e editar_projeto.php:
   validação, gravação (com prepared statements) e utilitários de HTML.
   Uso: require "funcoes_projeto.php"; (depois do require "conexao.php")
   ========================================================== */

/* ==========================================================
   FUNÇÕES AUXILIARES
   ========================================================== */

// Escapa texto para exibir com segurança no HTML.
function h($texto)
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, "UTF-8");
}

// Envia uma resposta JSON para o JavaScript sem recarregar a página.
// $erros é uma lista de mensagens detalhadas (qual tarefa tem problema).
function responderAjax($sucesso, $mensagem, $erros = [], $extras = [])
{
    header("Content-Type: application/json; charset=utf-8");

    echo json_encode(array_merge([
        "sucesso"  => $sucesso,
        "mensagem" => $mensagem,
        "erros"    => $erros
    ], $extras), JSON_UNESCAPED_UNICODE);

    exit;
}

// Prepara e executa uma consulta, devolvendo o statement.
// Ex.: executar($conn, "DELETE FROM tarefas WHERE id_tarefa = ?", "i", $id);
function executar($conn, $sql, $tipos = "", ...$parametros)
{
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new Exception(mysqli_error($conn));
    }

    if ($tipos !== "") {
        mysqli_stmt_bind_param($stmt, $tipos, ...$parametros);
    }

    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception(mysqli_stmt_error($stmt));
    }

    return $stmt;
}

// Devolve todas as linhas de um statement como array associativo.
function buscarTodos($stmt)
{
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

// Devolve as pessoas que podem ser responsáveis por tarefas e subtarefas.
function buscarPessoas($conn)
{
    return mysqli_fetch_all(
        mysqli_query($conn, "SELECT cod_pessoa, nome FROM pessoas ORDER BY nome"),
        MYSQLI_ASSOC
    );
}

// Define o status automático a partir da contagem de itens.
function calcularStatus($total, $concluidas, $pendentes)
{
    if ($total == 0 || $pendentes == $total) {
        return "pendente";
    }

    if ($concluidas == $total) {
        return "concluido";
    }

    return "andamento";
}

// Verifica se o item (tarefa ou subtarefa) não tem nenhum responsável marcado.
function semResponsavel($item)
{
    $responsaveis = $item["responsaveis"] ?? [];

    return !is_array($responsaveis) || count($responsaveis) === 0;
}

// Imprime as opções do <select> de status.
function opcoesStatus($statusAtual)
{
    $opcoes = [
        "pendente"  => "Pendente",
        "andamento" => "Em andamento",
        "concluido" => "Concluído",
        "nao_viavel" => "Não Viável"
    ];

    foreach ($opcoes as $valor => $rotulo) {
        $selecionado = $valor === $statusAtual ? "selected" : "";
        echo "<option value=\"$valor\" $selecionado>$rotulo</option>";
    }
}

// Imprime os chips (checkboxes) de responsáveis.
function chipsResponsaveis($pessoas, $nomeCampo, $selecionados)
{
    foreach ($pessoas as $pessoa) {
        $codPessoa = (int) $pessoa["cod_pessoa"];
        $marcado = in_array($codPessoa, $selecionados, true) ? "checked" : "";

        echo '<label class="chip">';
        echo "<input type=\"checkbox\" name=\"" . h($nomeCampo) . "\" value=\"$codPessoa\" $marcado>";
        echo "<span>" . h($pessoa["nome"]) . "</span>";
        echo "</label>";
    }
}

/* ==========================================================
   VALIDAÇÃO DO PROJETO
   ========================================================== */
function validarProjeto($nome, $dataInicio, $dataPrazo)
{
    $erros = [];

    if (trim($nome) === "") {
        $erros[] = "Projeto: falta o nome.";
    }

    if ($dataInicio === "") {
        $erros[] = "Projeto: falta a data de início.";
    }

    if ($dataPrazo === "") {
        $erros[] = "Projeto: falta o prazo de entrega.";
    } elseif ($dataInicio !== "" && $dataPrazo < $dataInicio) {
        $erros[] = "Projeto: o prazo de entrega não pode ser anterior à data de início.";
    }

    return $erros;
}

/* ==========================================================
   VALIDAÇÃO DAS TAREFAS (roda antes de gravar qualquer coisa)
   Devolve uma lista com TODOS os problemas, dizendo qual
   tarefa ou subtarefa está com prazo ou responsável faltando.
   ========================================================== */
function validarTarefas($tarefasPost)
{
    $erros = [];
    $numeroTarefa = 0;

    foreach ($tarefasPost as $tarefa) {
        // Tarefas marcadas para exclusão não precisam ser validadas
        if (!empty($tarefa["excluir"])) {
            continue;
        }

        $numeroTarefa++;
        $idTarefa = (int) ($tarefa["id_tarefa"] ?? 0);
        $nome = trim($tarefa["nome"] ?? "");

        // Tarefa nova deixada vazia é ignorada ao salvar
        if ($nome === "" && $idTarefa === 0) {
            continue;
        }

        $rotulo = $nome !== "" ? "Tarefa \"$nome\"" : "Tarefa $numeroTarefa";

        if ($nome === "") {
            $erros[] = "$rotulo: falta o nome.";
        }

        if (trim($tarefa["data_prazo"] ?? "") === "") {
            $erros[] = "$rotulo: falta o prazo.";
        }

        // Valida as subtarefas e descobre se a tarefa possui alguma
        $possuiSubtarefas = false;
        $numeroSubtarefa = 0;

        foreach (($tarefa["subtarefas"] ?? []) as $subtarefa) {
            if (!empty($subtarefa["excluir"])) {
                continue;
            }

            $numeroSubtarefa++;
            $idSubtarefa = (int) ($subtarefa["id_subtarefa"] ?? 0);
            $nomeSub = trim($subtarefa["nome"] ?? "");

            // Subtarefa nova deixada vazia é ignorada ao salvar
            if ($nomeSub === "" && $idSubtarefa === 0) {
                continue;
            }

            $possuiSubtarefas = true;

            $rotuloSub = $nomeSub !== ""
                ? "Subtarefa \"$nomeSub\""
                : "Subtarefa $numeroSubtarefa";
            $rotuloSub .= " ($rotulo)";

            if ($nomeSub === "") {
                $erros[] = "$rotuloSub: falta o nome.";
            }

            if (trim($subtarefa["data_prazo"] ?? "") === "") {
                $erros[] = "$rotuloSub: falta o prazo.";
            }

            if (semResponsavel($subtarefa)) {
                $erros[] = "$rotuloSub: falta pelo menos um responsável.";
            }
        }

        // Tarefa sem subtarefas precisa ter responsável própria
        if (!$possuiSubtarefas && semResponsavel($tarefa)) {
            $erros[] = "$rotulo: falta pelo menos um responsável.";
        }
    }

    return $erros;
}

/* ==========================================================
   FUNÇÕES DE GRAVAÇÃO
   ========================================================== */

// Regrava os responsáveis de uma tarefa ou subtarefa.
// $tabela e $colunaId vêm sempre do código, nunca do usuário.
function salvarResponsaveis($conn, $tabela, $colunaId, $id, $responsaveis)
{
    // Remove os anteriores para gravar a seleção atual
    executar($conn, "DELETE FROM $tabela WHERE $colunaId = ?", "i", $id);

    foreach ($responsaveis as $codPessoa) {
        $codPessoa = (int) $codPessoa;

        if ($codPessoa <= 0) {
            continue;
        }

        executar(
            $conn,
            "INSERT INTO $tabela ($colunaId, cod_pessoa) VALUES (?, ?)",
            "ii",
            $id,
            $codPessoa
        );
    }
}

// Exclui uma tarefa com subtarefas e responsáveis.
function excluirTarefa($conn, $idProjeto, $idTarefa)
{
    // Garante que a tarefa pertence mesmo a este projeto
    $dados = buscarTodos(executar(
        $conn,
        "SELECT id_tarefa FROM tarefas WHERE id_tarefa = ? AND id_projeto = ?",
        "ii",
        $idTarefa,
        $idProjeto
    ));

    if (empty($dados)) {
        return;
    }

    executar(
        $conn,
        "DELETE sr FROM subtarefas_responsaveis sr
         INNER JOIN subtarefas s ON s.id_subtarefa = sr.id_subtarefa
         WHERE s.id_tarefa = ?",
        "i",
        $idTarefa
    );
    executar($conn, "DELETE FROM subtarefas WHERE id_tarefa = ?", "i", $idTarefa);
    executar($conn, "DELETE FROM tarefas_responsaveis WHERE id_tarefa = ?", "i", $idTarefa);
    executar($conn, "DELETE FROM tarefas WHERE id_tarefa = ?", "i", $idTarefa);
}

// Cria ou atualiza uma subtarefa (e seus responsáveis).
function salvarSubtarefa($conn, $idTarefa, $subtarefa)
{
    $idSubtarefa = (int) ($subtarefa["id_subtarefa"] ?? 0);

    // Exclui uma subtarefa existente
    if (!empty($subtarefa["excluir"])) {
        if ($idSubtarefa > 0) {
            executar(
                $conn,
                "DELETE FROM subtarefas_responsaveis WHERE id_subtarefa = ?",
                "i",
                $idSubtarefa
            );
            executar(
                $conn,
                "DELETE FROM subtarefas WHERE id_subtarefa = ? AND id_tarefa = ?",
                "ii",
                $idSubtarefa,
                $idTarefa
            );
        }
        return;
    }

    $nome = trim($subtarefa["nome"] ?? "");

    // Ignora subtarefas novas deixadas vazias
    if ($nome === "" && $idSubtarefa === 0) {
        return;
    }

    $descricao = trim($subtarefa["descricao"] ?? "");
    $prazo = $subtarefa["data_prazo"] ?? "";
    $status = $subtarefa["status"] ?? "pendente";
    $caminhoArquivo = trim($subtarefa["caminho_arquivo"] ?? "");

    if ($idSubtarefa > 0) {
        executar(
            $conn,
            "UPDATE subtarefas
             SET nome = ?, descricao = ?, data_prazo = ?,
                 status = ?, caminho_arquivo = ?
             WHERE id_subtarefa = ? AND id_tarefa = ?",
            "sssssii",
            $nome,
            $descricao,
            $prazo,
            $status,
            $caminhoArquivo,
            $idSubtarefa,
            $idTarefa
        );
    } else {
        executar(
            $conn,
            "INSERT INTO subtarefas
                (id_tarefa, nome, descricao, data_prazo, status, data_criacao, caminho_arquivo)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            "issssss",
            $idTarefa,
            $nome,
            $descricao,
            $prazo,
            $status,
            date("Y-m-d"),
            $caminhoArquivo
        );
        $idSubtarefa = mysqli_insert_id($conn);
    }

    salvarResponsaveis(
        $conn,
        "subtarefas_responsaveis",
        "id_subtarefa",
        $idSubtarefa,
        $subtarefa["responsaveis"] ?? []
    );
}

// Quantas subtarefas a tarefa tem gravadas no banco.
function contarSubtarefas($conn, $idTarefa)
{
    $dados = buscarTodos(executar(
        $conn,
        "SELECT COUNT(*) AS total FROM subtarefas WHERE id_tarefa = ?",
        "i",
        $idTarefa
    ));

    return (int) $dados[0]["total"];
}

// Se a tarefa tem subtarefas, o status dela passa a ser automático.
function atualizarStatusTarefa($conn, $idTarefa)
{
    $dados = buscarTodos(executar(
        $conn,
        "SELECT
            COUNT(*) AS total,
            SUM(status = 'concluido') AS concluidas,
            SUM(status = 'pendente') AS pendentes
         FROM subtarefas
         WHERE id_tarefa = ?",
        "i",
        $idTarefa
    ))[0];

    if ($dados["total"] == 0) {
        return;
    }

    $novoStatus = calcularStatus($dados["total"], $dados["concluidas"], $dados["pendentes"]);

    executar(
        $conn,
        "UPDATE tarefas SET status = ? WHERE id_tarefa = ?",
        "si",
        $novoStatus,
        $idTarefa
    );
}

// Cria ou atualiza uma tarefa, seus responsáveis e suas subtarefas.
function salvarTarefa($conn, $idProjeto, $tarefa)
{
    $idTarefa = (int) ($tarefa["id_tarefa"] ?? 0);

    // Tarefa marcada para exclusão
    if (!empty($tarefa["excluir"])) {
        if ($idTarefa > 0) {
            excluirTarefa($conn, $idProjeto, $idTarefa);
        }
        return;
    }

    $nome = trim($tarefa["nome"] ?? "");

    // Ignora tarefas novas deixadas vazias
    if ($nome === "" && $idTarefa === 0) {
        return;
    }

    $descricao = trim($tarefa["descricao"] ?? "");
    $prazo = $tarefa["data_prazo"] ?? "";
    $status = $tarefa["status"] ?? "pendente";
    $caminhoArquivo = trim($tarefa["caminho_arquivo"] ?? "");

    if ($idTarefa > 0) {
        executar(
            $conn,
            "UPDATE tarefas
             SET nome = ?, descricao = ?, data_prazo = ?,
                 status = ?, caminho_arquivo = ?
             WHERE id_tarefa = ? AND id_projeto = ?",
            "sssssii",
            $nome,
            $descricao,
            $prazo,
            $status,
            $caminhoArquivo,
            $idTarefa,
            $idProjeto
        );
    } else {
        executar(
            $conn,
            "INSERT INTO tarefas
                (id_projeto, nome, descricao, data_prazo, status, data_criacao, caminho_arquivo)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            "issssss",
            $idProjeto,
            $nome,
            $descricao,
            $prazo,
            $status,
            date("Y-m-d"),
            $caminhoArquivo
        );
        $idTarefa = mysqli_insert_id($conn);
    }

    foreach (($tarefa["subtarefas"] ?? []) as $subtarefa) {
        salvarSubtarefa($conn, $idTarefa, $subtarefa);
    }

    // Tarefa com subtarefas não tem responsável próprio (quem responde são
    // as subtarefas), então os responsáveis dela são removidos do banco.
    // Sem subtarefas, grava os responsáveis marcados normalmente.
    if (contarSubtarefas($conn, $idTarefa) > 0) {
        executar(
            $conn,
            "DELETE FROM tarefas_responsaveis WHERE id_tarefa = ?",
            "i",
            $idTarefa
        );
    } else {
        salvarResponsaveis(
            $conn,
            "tarefas_responsaveis",
            "id_tarefa",
            $idTarefa,
            $tarefa["responsaveis"] ?? []
        );
    }

    atualizarStatusTarefa($conn, $idTarefa);
}

// Recalcula o status do projeto com base nas tarefas e subtarefas.
function atualizarStatusProjeto($conn, $idProjeto)
{
    $dados = buscarTodos(executar(
        $conn,
        "SELECT
            COUNT(*) AS total,
            SUM(status = 'concluido') AS concluidas,
            SUM(status = 'pendente') AS pendentes
         FROM (
             SELECT status
             FROM tarefas
             WHERE id_projeto = ?

             UNION ALL

             SELECT s.status
             FROM subtarefas s
             INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
             WHERE t.id_projeto = ?
         ) AS atividades",
        "ii",
        $idProjeto,
        $idProjeto
    ))[0];

    $novoStatus = calcularStatus($dados["total"], $dados["concluidas"], $dados["pendentes"]);

    executar(
        $conn,
        "UPDATE projetos SET status = ? WHERE id_projeto = ?",
        "si",
        $novoStatus,
        $idProjeto
    );
}