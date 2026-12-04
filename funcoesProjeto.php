<?php
/* ==========================================================
   funcoesProjeto.php
   Funções compartilhadas por criar_projeto.php e editar_projeto.php:
   validação, gravação (com prepared statements) e utilitários de HTML.
   Uso: require "funcoesProjeto.php"; (depois do require "conexao.php")

   Observação sobre o banco: todas as chaves estrangeiras de subprojetos,
   tarefas, subtarefas e responsáveis usam ON DELETE CASCADE. Apagar uma
   tarefa apaga suas subtarefas e responsáveis; apagar um subprojeto apaga
   suas tarefas. Por isso, sempre MOVA as tarefas antes de apagar um
   subprojeto que precise preservá-las.
   ========================================================== */

/* ==========================================================
   CONSTANTES
   ========================================================== */

// Status aceitos (valor => rótulo). Também é enviado ao JavaScript.
const ROTULOS_STATUS = [
    "pendente"   => "Pendente",
    "andamento"  => "Em andamento",
    "concluido"  => "Concluído",
    "nao_viavel" => "Não viável"
];

const CRITICIDADES = ["baixa", "media", "alta"];

// Condição SQL: a tarefa pertence ao projeto diretamente ou por um subprojeto dele.
// Parâmetros: (id_projeto, id_projeto) => tipos "ii".
const TAREFA_DO_PROJETO = "(id_projeto = ? OR id_subprojeto IN
    (SELECT id_subprojeto FROM subprojetos WHERE id_projeto = ?))";

/* ==========================================================
   FUNÇÕES AUXILIARES
   ========================================================== */

// Escapa texto para exibir com segurança no HTML.
function h($texto)
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, "UTF-8");
}

// Lista de status válidos.
function statusValidos()
{
    return array_keys(ROTULOS_STATUS);
}

// Devolve $valor se estiver na lista de permitidos; senão, o padrão.
function valorPermitido($valor, $permitidos, $padrao)
{
    return in_array($valor, $permitidos, true) ? $valor : $padrao;
}

// Confere se a string é uma data real no formato AAAA-MM-DD.
function dataValida($data)
{
    if (!is_string($data)) {
        return false;
    }

    $objeto = DateTime::createFromFormat("Y-m-d", $data);

    return $objeto && $objeto->format("Y-m-d") === $data;
}

// Lê um campo de texto de um item do POST (já com trim), tolerando valores inesperados.
function campoTexto($item, $chave)
{
    $valor = is_array($item) ? ($item[$chave] ?? "") : "";

    return is_scalar($valor) ? trim((string) $valor) : "";
}

// Lê uma lista (array) do POST; qualquer outra coisa vira lista vazia.
function postLista($chave)
{
    return isset($_POST[$chave]) && is_array($_POST[$chave]) ? $_POST[$chave] : [];
}

// Registra o erro técnico no log do servidor (sem mostrar ao usuário).
function registrarErroInterno($erro)
{
    error_log("[projeto] " . $erro->getMessage() . " em " . $erro->getFile() . ":" . $erro->getLine());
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

// Devolve a linha do projeto ou null se não existir.
function buscarProjeto($conn, $idProjeto)
{
    return buscarTodos(executar(
        $conn,
        "SELECT * FROM projetos WHERE id_projeto = ?",
        "i",
        $idProjeto
    ))[0] ?? null;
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
    foreach (ROTULOS_STATUS as $valor => $rotulo) {
        $selecionado = $valor === $statusAtual ? "selected" : "";
        echo "<option value=\"" . h($valor) . "\" $selecionado>" . h($rotulo) . "</option>";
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
   VERIFICAÇÃO DE PERTENCIMENTO
   Impedem que um POST adulterado mexa em registros de outro projeto.
   ========================================================== */

function tarefaPertenceAoProjeto($conn, $idProjeto, $idTarefa)
{
    return !empty(buscarTodos(executar(
        $conn,
        "SELECT 1 FROM tarefas WHERE id_tarefa = ? AND " . TAREFA_DO_PROJETO,
        "iii",
        $idTarefa,
        $idProjeto,
        $idProjeto
    )));
}

function subtarefaPertenceATarefa($conn, $idTarefa, $idSubtarefa)
{
    return !empty(buscarTodos(executar(
        $conn,
        "SELECT 1 FROM subtarefas WHERE id_subtarefa = ? AND id_tarefa = ?",
        "ii",
        $idSubtarefa,
        $idTarefa
    )));
}

function subprojetoPertenceAoProjeto($conn, $idProjeto, $idSubprojeto)
{
    return !empty(buscarTodos(executar(
        $conn,
        "SELECT 1 FROM subprojetos WHERE id_subprojeto = ? AND id_projeto = ?",
        "ii",
        $idSubprojeto,
        $idProjeto
    )));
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
    } elseif (!dataValida($dataInicio)) {
        $erros[] = "Projeto: a data de início é inválida.";
    }

    if ($dataPrazo === "") {
        $erros[] = "Projeto: falta o prazo de entrega.";
    } elseif (!dataValida($dataPrazo)) {
        $erros[] = "Projeto: o prazo de entrega é inválido.";
    } elseif (dataValida($dataInicio) && $dataPrazo < $dataInicio) {
        $erros[] = "Projeto: o prazo de entrega não pode ser anterior à data de início.";
    }

    return $erros;
}

// Confere se o prazo existe, é uma data real e está dentro de [$minimo, $maximo].
// Limites vazios são ignorados. Devolve a mensagem de erro ou null.
function validarPrazo($rotulo, $prazo, $minimo, $maximo, $mensagemFora)
{
    if ($prazo === "") {
        return "$rotulo: falta o prazo.";
    }

    if (!dataValida($prazo)) {
        return "$rotulo: o prazo é uma data inválida.";
    }

    if (($minimo !== "" && $prazo < $minimo) || ($maximo !== "" && $prazo > $maximo)) {
        return "$rotulo: $mensagemFora";
    }

    return null;
}

/* ==========================================================
   VALIDAÇÃO DAS TAREFAS (roda antes de gravar qualquer coisa)
   Devolve uma lista com TODOS os problemas, dizendo qual
   tarefa ou subtarefa está com prazo ou responsável faltando.
   $dataInicio e $dataPrazoProjeto ("" = sem limite) definem o período permitido.
   $periodo ("do projeto" ou "do subprojeto") só muda o texto da mensagem de erro;
   para tarefas de subprojeto, $dataPrazoProjeto recebe o prazo do subprojeto.
   ========================================================== */
function validarTarefas($tarefasPost, $dataInicio = "", $dataPrazoProjeto = "", $periodo = "do projeto")
{
    $erros = [];
    $numeroTarefa = 0;

    foreach ($tarefasPost as $tarefa) {
        // Itens inválidos e tarefas marcadas para exclusão não são validados
        if (!is_array($tarefa) || !empty($tarefa["excluir"])) {
            continue;
        }

        $numeroTarefa++;
        $idTarefa = (int) ($tarefa["id_tarefa"] ?? 0);
        $nome = campoTexto($tarefa, "nome");

        // Tarefa nova deixada vazia é ignorada ao salvar
        if ($nome === "" && $idTarefa === 0) {
            continue;
        }

        $rotulo = $nome !== "" ? "Tarefa \"$nome\"" : "Tarefa $numeroTarefa";

        if ($nome === "") {
            $erros[] = "$rotulo: falta o nome.";
        }

        $prazoTarefa = campoTexto($tarefa, "data_prazo");
        $erroPrazo = validarPrazo(
            $rotulo,
            $prazoTarefa,
            $dataInicio,
            $dataPrazoProjeto,
            "o prazo está fora do período $periodo."
        );

        if ($erroPrazo !== null) {
            $erros[] = $erroPrazo;
        }

        // O prazo da subtarefa não pode passar do prazo da própria tarefa
        $limiteSubtarefa = dataValida($prazoTarefa) ? $prazoTarefa : $dataPrazoProjeto;

        // Valida as subtarefas e descobre se a tarefa possui alguma
        $possuiSubtarefas = false;
        $numeroSubtarefa = 0;
        $subtarefas = is_array($tarefa["subtarefas"] ?? null) ? $tarefa["subtarefas"] : [];

        foreach ($subtarefas as $subtarefa) {
            if (!is_array($subtarefa) || !empty($subtarefa["excluir"])) {
                continue;
            }

            $numeroSubtarefa++;
            $idSubtarefa = (int) ($subtarefa["id_subtarefa"] ?? 0);
            $nomeSub = campoTexto($subtarefa, "nome");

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

            $erroPrazoSub = validarPrazo(
                $rotuloSub,
                campoTexto($subtarefa, "data_prazo"),
                $dataInicio,
                $limiteSubtarefa,
                "o prazo está fora do período permitido."
            );

            if ($erroPrazoSub !== null) {
                $erros[] = $erroPrazoSub;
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

// Valida os subprojetos e as tarefas cadastradas dentro de cada um.
function validarSubprojetos($subprojetosPost, $dataInicio = "", $dataPrazoProjeto = "")
{
    $erros = [];
    $numero = 0;

    foreach ($subprojetosPost as $subprojeto) {
        if (!is_array($subprojeto) || !empty($subprojeto["excluir"])) {
            continue;
        }

        $nome = campoTexto($subprojeto, "nome");
        $id = (int) ($subprojeto["id_subprojeto"] ?? 0);

        // Um subprojeto novo totalmente vazio é ignorado.
        if ($nome === "" && $id === 0) {
            continue;
        }

        $numero++;
        $rotulo = $nome !== "" ? "Subprojeto \"$nome\"" : "Subprojeto $numero";

        if ($nome === "") {
            $erros[] = "$rotulo: falta o nome.";
        }

        // O prazo do subprojeto precisa estar dentro do período do projeto
        $prazoSubprojeto = campoTexto($subprojeto, "data_prazo");
        $erroPrazo = validarPrazo(
            $rotulo,
            $prazoSubprojeto,
            $dataInicio,
            $dataPrazoProjeto,
            "o prazo está fora do período do projeto."
        );

        if ($erroPrazo !== null) {
            $erros[] = $erroPrazo;
        }

        // As tarefas ficam dentro do prazo do subprojeto. Se o prazo dele está
        // com problema, usa o do projeto para não repetir o mesmo erro nas tarefas.
        $prazoSubprojetoOk = $erroPrazo === null;
        $limiteTarefas = $prazoSubprojetoOk ? $prazoSubprojeto : $dataPrazoProjeto;
        $periodoTarefas = $prazoSubprojetoOk ? "do subprojeto" : "do projeto";

        $tarefas = is_array($subprojeto["tarefas"] ?? null) ? $subprojeto["tarefas"] : [];

        foreach (validarTarefas($tarefas, $dataInicio, $limiteTarefas, $periodoTarefas) as $erro) {
            $erros[] = "$rotulo: $erro";
        }
    }

    return $erros;
}

// Valida somente a estrutura escolhida: tarefas diretas OU subprojetos.
// Usada por criar_projeto.php e editar_projeto.php.
function validarEstrutura($temSubprojetos, $tarefasPost, $subprojetosPost, $dataInicio, $dataPrazo)
{
    // Datas inválidas do projeto já são apontadas em validarProjeto()
    $inicio = dataValida($dataInicio) ? $dataInicio : "";
    $prazo = dataValida($dataPrazo) ? $dataPrazo : "";

    if (!$temSubprojetos) {
        return validarTarefas($tarefasPost, $inicio, $prazo);
    }

    $erros = validarSubprojetos($subprojetosPost, $inicio, $prazo);

    $comNome = array_filter($subprojetosPost, function ($item) {
        return is_array($item) && empty($item["excluir"]) && campoTexto($item, "nome") !== "";
    });

    if (empty($comNome)) {
        $erros[] = "Cadastre pelo menos um subprojeto.";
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

    if (!is_array($responsaveis)) {
        return;
    }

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

// Exclui uma tarefa. Subtarefas e responsáveis saem em cascata (ON DELETE CASCADE).
function excluirTarefa($conn, $idProjeto, $idTarefa)
{
    // Garante que a tarefa pertence mesmo a este projeto (direto ou via subprojeto)
    if (!tarefaPertenceAoProjeto($conn, $idProjeto, $idTarefa)) {
        return;
    }

    executar($conn, "DELETE FROM tarefas WHERE id_tarefa = ?", "i", $idTarefa);
}

// Cria ou atualiza uma subtarefa (e seus responsáveis).
function salvarSubtarefa($conn, $idTarefa, $subtarefa)
{
    if (!is_array($subtarefa)) {
        return;
    }

    $idSubtarefa = (int) ($subtarefa["id_subtarefa"] ?? 0);

    // Exclui uma subtarefa existente (os responsáveis saem em cascata)
    if (!empty($subtarefa["excluir"])) {
        if ($idSubtarefa > 0) {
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

    $nome = campoTexto($subtarefa, "nome");

    // Ignora subtarefas novas deixadas vazias
    if ($nome === "" && $idSubtarefa === 0) {
        return;
    }

    if ($idSubtarefa > 0 && !subtarefaPertenceATarefa($conn, $idTarefa, $idSubtarefa)) {
        throw new Exception("Subtarefa $idSubtarefa não pertence à tarefa $idTarefa.");
    }

    $descricao = campoTexto($subtarefa, "descricao");
    $prazo = campoTexto($subtarefa, "data_prazo");
    $status = valorPermitido(campoTexto($subtarefa, "status"), statusValidos(), "pendente");
    $caminhoArquivo = campoTexto($subtarefa, "caminho_arquivo");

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

// Atualiza automaticamente o status do subprojeto com base nas tarefas.
function atualizarStatusSubprojeto($conn, $idSubprojeto)
{
    $dados = buscarTodos(executar(
        $conn,
        "SELECT
            sp.status AS status_atual,
            COUNT(t.id_tarefa) AS total,
            COALESCE(SUM(t.status = 'concluido'), 0) AS concluidas,
            COALESCE(SUM(t.status = 'pendente'), 0) AS pendentes
         FROM subprojetos sp
         LEFT JOIN tarefas t ON t.id_subprojeto = sp.id_subprojeto
         WHERE sp.id_subprojeto = ?
         GROUP BY sp.id_subprojeto, sp.status",
        "i",
        $idSubprojeto
    ))[0] ?? null;

    if ($dados === null) {
        return;
    }

    // Não altera o status Não Viável.
    if ($dados["status_atual"] === "nao_viavel") {
        executar(
            $conn,
            "UPDATE subprojetos SET ativo = 0 WHERE id_subprojeto = ?",
            "i",
            $idSubprojeto
        );
        return;
    }

    // Sem tarefas, mantém o status escolhido manualmente.
    if ($dados["total"] == 0) {
        return;
    }

    $novoStatus = calcularStatus(
        $dados["total"],
        $dados["concluidas"],
        $dados["pendentes"]
    );

    // Atualiza somente o status.
    // Não altera ativo, pois ele depende da pausa manual.
    executar(
        $conn,
        "UPDATE subprojetos
         SET status = ?
         WHERE id_subprojeto = ?",
        "si",
        $novoStatus,
        $idSubprojeto
    );
}

// Cria ou atualiza uma tarefa, seus responsáveis e suas subtarefas.
// Tarefa de subprojeto guarda id_projeto = NULL; tarefa direta guarda id_subprojeto = NULL.
function salvarTarefa($conn, $idProjeto, $tarefa, $idSubprojeto = null)
{
    if (!is_array($tarefa)) {
        return;
    }

    $idTarefa = (int) ($tarefa["id_tarefa"] ?? 0);

    // Tarefa marcada para exclusão
    if (!empty($tarefa["excluir"])) {
        if ($idTarefa > 0) {
            excluirTarefa($conn, $idProjeto, $idTarefa);
        }
        return;
    }

    $nome = campoTexto($tarefa, "nome");

    // Ignora tarefas novas deixadas vazias
    if ($nome === "" && $idTarefa === 0) {
        return;
    }

    $descricao = campoTexto($tarefa, "descricao");
    $prazo = campoTexto($tarefa, "data_prazo");
    $status = valorPermitido(campoTexto($tarefa, "status"), statusValidos(), "pendente");
    $caminhoArquivo = campoTexto($tarefa, "caminho_arquivo");

    $donoProjeto = $idSubprojeto === null ? $idProjeto : null;

    if ($idTarefa > 0) {
        // Aceita a tarefa estar hoje direta ou em qualquer subprojeto deste projeto
        // (é o que permite converter o projeto para subprojetos sem perder edições).
        if (!tarefaPertenceAoProjeto($conn, $idProjeto, $idTarefa)) {
            throw new Exception("Tarefa $idTarefa não pertence ao projeto $idProjeto.");
        }

        executar(
            $conn,
            "UPDATE tarefas
             SET id_projeto = ?, id_subprojeto = ?,
                 nome = ?, descricao = ?, data_prazo = ?,
                 status = ?, caminho_arquivo = ?
             WHERE id_tarefa = ?",
            "iisssssi",
            $donoProjeto,
            $idSubprojeto,
            $nome,
            $descricao,
            $prazo,
            $status,
            $caminhoArquivo,
            $idTarefa
        );
    } else {
        executar(
            $conn,
            "INSERT INTO tarefas
                (id_projeto, id_subprojeto, nome, descricao, data_prazo, status, data_criacao, caminho_arquivo)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            "iissssss",
            $donoProjeto,
            $idSubprojeto,
            $nome,
            $descricao,
            $prazo,
            $status,
            date("Y-m-d"),
            $caminhoArquivo
        );
        $idTarefa = mysqli_insert_id($conn);
    }

    $subtarefas = is_array($tarefa["subtarefas"] ?? null) ? $tarefa["subtarefas"] : [];

    foreach ($subtarefas as $subtarefa) {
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

// Cria, atualiza ou exclui um subprojeto e grava suas tarefas.
// Excluir o subprojeto apaga as tarefas dele em cascata.
// Devolve o id do subprojeto salvo (ou null se nada foi salvo).
function salvarSubprojeto($conn, $idProjeto, $subprojeto)
{
    if (!is_array($subprojeto)) {
        return null;
    }

    $idSubprojeto = (int) ($subprojeto["id_subprojeto"] ?? 0);

    if (!empty($subprojeto["excluir"])) {
        if ($idSubprojeto > 0) {
            executar(
                $conn,
                "DELETE FROM subprojetos WHERE id_subprojeto = ? AND id_projeto = ?",
                "ii",
                $idSubprojeto,
                $idProjeto
            );
        }
        return null;
    }

    $nome = campoTexto($subprojeto, "nome");

    if ($nome === "" && $idSubprojeto === 0) {
        return null;
    }

    if ($idSubprojeto > 0 && !subprojetoPertenceAoProjeto($conn, $idProjeto, $idSubprojeto)) {
        throw new Exception("Subprojeto $idSubprojeto não pertence ao projeto $idProjeto.");
    }

    $descricao = campoTexto($subprojeto, "descricao");
    $status = valorPermitido(campoTexto($subprojeto, "status"), statusValidos(), "pendente");

    // Prazo do subprojeto (a validação já garantiu que existe e está dentro do projeto)
    $prazo = campoTexto($subprojeto, "data_prazo");
    $prazo = $prazo === "" ? null : $prazo;

    // Define se o subprojeto deve ficar ativo.
    $pausado = !empty($subprojeto["pausado"]);
    $ativo = ($status === "nao_viavel" || $pausado) ? 0 : 1;

    if ($idSubprojeto > 0) {
        executar(
            $conn,
            "UPDATE subprojetos
             SET nome = ?, descricao = ?, data_prazo = ?, status = ?, ativo = ?
             WHERE id_subprojeto = ? AND id_projeto = ?",
            "ssssiii",
            $nome,
            $descricao,
            $prazo,
            $status,
            $ativo,
            $idSubprojeto,
            $idProjeto
        );
    } else {
        executar(
            $conn,
            "INSERT INTO subprojetos
                (id_projeto, nome, descricao, data_prazo, status, ativo)
             VALUES (?, ?, ?, ?, ?, ?)",
            "issssi",
            $idProjeto,
            $nome,
            $descricao,
            $prazo,
            $status,
            $ativo
        );

        $idSubprojeto = mysqli_insert_id($conn);
    }

    $tarefas = is_array($subprojeto["tarefas"] ?? null) ? $subprojeto["tarefas"] : [];

    foreach ($tarefas as $tarefa) {
        salvarTarefa($conn, $idProjeto, $tarefa, $idSubprojeto);
    }

    // Atualiza o status sem sobrescrever o valor de ativo.
    atualizarStatusSubprojeto($conn, $idSubprojeto);

    return $idSubprojeto;
}

// Move tarefas que ainda pertencem diretamente ao projeto para um subprojeto.
// Os IDs das tarefas são preservados; subtarefas e responsáveis continuam vinculados.
function moverTarefasParaSubprojeto($conn, $idProjeto, $idSubprojeto)
{
    executar(
        $conn,
        "UPDATE tarefas
         SET id_projeto = NULL,
             id_subprojeto = ?
         WHERE id_projeto = ?
           AND id_subprojeto IS NULL",
        "ii",
        $idSubprojeto,
        $idProjeto
    );
}

// Volta as tarefas de todos os subprojetos para o projeto e apaga os subprojetos.
// ATENÇÃO: por causa do ON DELETE CASCADE, apagar um subprojeto com tarefa ainda
// ligada a ele apagaria a tarefa. Por isso confere antes de apagar.
function moverTarefasDosSubprojetosParaProjeto($conn, $idProjeto)
{
    $subprojetos = buscarTodos(executar(
        $conn,
        "SELECT id_subprojeto FROM subprojetos WHERE id_projeto = ?",
        "i",
        $idProjeto
    ));

    if (empty($subprojetos)) {
        return;
    }

    executar(
        $conn,
        "UPDATE tarefas
         SET id_projeto = ?, id_subprojeto = NULL
         WHERE id_subprojeto IN (SELECT id_subprojeto FROM subprojetos WHERE id_projeto = ?)",
        "ii",
        $idProjeto,
        $idProjeto
    );

    $restantes = buscarTodos(executar(
        $conn,
        "SELECT COUNT(*) AS total FROM tarefas
         WHERE id_subprojeto IN (SELECT id_subprojeto FROM subprojetos WHERE id_projeto = ?)",
        "i",
        $idProjeto
    ))[0]["total"];

    if ((int) $restantes > 0) {
        throw new Exception("Não foi possível mover as tarefas dos subprojetos; operação cancelada.");
    }

    executar($conn, "DELETE FROM subprojetos WHERE id_projeto = ?", "i", $idProjeto);
}

// Recalcula o status do projeto com base nas tarefas e subtarefas
// (inclusive as que estão dentro de subprojetos).
function atualizarStatusProjeto($conn, $idProjeto, $forcarAtualizacao = false)
{
    // Verifica se o projeto está marcado como não viável
    $projeto = buscarProjeto($conn, $idProjeto);

    if ($projeto === null) {
        return;
    }

    if ($projeto["status"] === "nao_viavel" && !$forcarAtualizacao) {
        return;
    }

    $dados = buscarTodos(executar(
        $conn,
        "SELECT
            COUNT(*) AS total,
            COALESCE(SUM(status = 'concluido'), 0) AS concluidas,
            COALESCE(SUM(status = 'pendente'), 0) AS pendentes
         FROM (
             SELECT t.status
             FROM tarefas t
             WHERE t.id_projeto = ?
                OR t.id_subprojeto IN (
                    SELECT id_subprojeto FROM subprojetos WHERE id_projeto = ?
                )

             UNION ALL

             SELECT s.status
             FROM subtarefas s
             INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
             WHERE t.id_projeto = ?
                OR t.id_subprojeto IN (
                    SELECT id_subprojeto FROM subprojetos WHERE id_projeto = ?
                )
         ) AS atividades",
        "iiii",
        $idProjeto,
        $idProjeto,
        $idProjeto,
        $idProjeto
    ))[0];

    $novoStatus = calcularStatus(
        $dados["total"],
        $dados["concluidas"],
        $dados["pendentes"]
    );

    executar(
        $conn,
        "UPDATE projetos SET status = ? WHERE id_projeto = ?",
        "si",
        $novoStatus,
        $idProjeto
    );
}