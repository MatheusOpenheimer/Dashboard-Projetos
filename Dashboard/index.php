<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | CUSTOM</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Exo+2:ital,wght@0,500;0,700;1,800&family=Public+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body>

    <!-- ===== NAVBAR ===== -->
    <header class="navbar">
        <a href="index.php" class="brand"></a>

        <nav class="nav-links" aria-label="Principal">
            <a href="index.php" class="nav-btn  active">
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
        <button type="button" id="btn-tema" class="btn-tema">
    🌙 Modo escuro
</button>
    </header>
    <?php 
    require "conexao.php";
    $data = date("Y-m-d");

    // ===== PESSOAS DISPONÍVEIS NO FILTRO =====
    $sqlPessoasFiltro = "SELECT cod_pessoa, nome FROM pessoas ORDER BY nome";
    $pessoasFiltro = mysqli_query($conn, $sqlPessoasFiltro);


    // ===== DADOS DO GRÁFICO DE ATIVIDADES POR RESPONSÁVEL =====
    $sqlGrafico = "
        SELECT
            p.cod_pessoa,
            p.nome,
            COALESCE(SUM(atividades.status = 'pendente'), 0) AS pendentes,
            COALESCE(SUM(atividades.status = 'andamento'), 0) AS andamento,
            COALESCE(SUM(atividades.status = 'concluido'), 0) AS concluidas

        FROM pessoas p

        LEFT JOIN (
            -- Tarefas que não possuem subtarefas.
            SELECT
                tr.cod_pessoa,
                t.status
            FROM tarefas t
            INNER JOIN tarefas_responsaveis tr
                ON tr.id_tarefa = t.id_tarefa
            WHERE NOT EXISTS (
                SELECT 1
                FROM subtarefas s
                WHERE s.id_tarefa = t.id_tarefa
            )

            UNION ALL

            -- Subtarefas, independentemente do status da tarefa principal.
            SELECT
                sr.cod_pessoa,
                s.status
            FROM subtarefas s
            INNER JOIN subtarefas_responsaveis sr
                ON sr.id_subtarefa = s.id_subtarefa
        ) AS atividades
            ON atividades.cod_pessoa = p.cod_pessoa

        GROUP BY p.cod_pessoa, p.nome
        ORDER BY p.nome
    ";

    $resultadoGrafico = mysqli_query($conn, $sqlGrafico);

    $nomesPessoas = [];
    $dadosPendentes = [];
    $dadosAndamento = [];
    $dadosConcluidas = [];

    if ($resultadoGrafico) {
        while ($pessoa = mysqli_fetch_assoc($resultadoGrafico)) {
            $nomesPessoas[] = $pessoa["nome"];
            $dadosPendentes[] = (int) $pessoa["pendentes"];
            $dadosAndamento[] = (int) $pessoa["andamento"];
            $dadosConcluidas[] = (int) $pessoa["concluidas"];
        }
    }


    $cont = "SELECT
            COUNT(*)                                              AS total,
            SUM(status = 'andamento')                             AS andamento,
            SUM(status = 'concluido')                             AS concluidos,
            SUM(data_prazo < '$data' AND status <> 'concluido') AS atrasados
        FROM projetos";
    if ($dados = mysqli_query($conn, $cont))  {
        $cont_projetos = mysqli_fetch_assoc($dados);
    } else {
        $cont_projetos = "ERROR";
    }

    // ===== INDICADORES POR RESPONSÁVEL =====
    $indicadoresPessoas = [];

    $sqlIndicadores = "
        SELECT
            p.cod_pessoa,
            p.nome,
            SUM(CASE
                WHEN atividades.data_prazo < ?
                AND atividades.status <> 'concluido'
                THEN 1 ELSE 0
            END) AS atrasadas,

            SUM(CASE
                WHEN atividades.status = 'concluido'
                THEN 1 ELSE 0
            END) AS concluidas,

            SUM(CASE
                WHEN atividades.status = 'andamento'
                THEN 1 ELSE 0
            END) AS andamento,

            SUM(CASE
                WHEN atividades.status = 'pendente'
                THEN 1 ELSE 0
            END) AS pendentes

        FROM (
            -- Tarefas que não possuem subtarefas
            SELECT
                tr.cod_pessoa,
                t.status,
                t.data_prazo
            FROM tarefas t
            INNER JOIN tarefas_responsaveis tr
                ON tr.id_tarefa = t.id_tarefa
            WHERE NOT EXISTS (
                SELECT 1
                FROM subtarefas s
                WHERE s.id_tarefa = t.id_tarefa
            )

            UNION ALL

            -- Todas as subtarefas
            SELECT
                sr.cod_pessoa,
                s.status,
                s.data_prazo
            FROM subtarefas s
            INNER JOIN subtarefas_responsaveis sr
                ON sr.id_subtarefa = s.id_subtarefa
        ) AS atividades

        INNER JOIN pessoas p
            ON p.cod_pessoa = atividades.cod_pessoa

        GROUP BY p.cod_pessoa, p.nome
        ORDER BY p.nome
    ";

    $stmtIndicadores = mysqli_prepare($conn, $sqlIndicadores);
    mysqli_stmt_bind_param($stmtIndicadores, "s", $data);
    mysqli_stmt_execute($stmtIndicadores);

    $resultadoIndicadores = mysqli_stmt_get_result($stmtIndicadores);

    while ($pessoa = mysqli_fetch_assoc($resultadoIndicadores)) {
        $indicadoresPessoas[] = $pessoa;
    }

    ?>
    <!-- ===== DASHBOARD ===== -->
    <main class="dashboard">
        <!-- Cabeçalho -->
        <section class="dashboard-header">
            <div>
                <h1>PAINEL DE PROJETOS</h1>
                <p>Acompanhe o andamento dos projetos da CUSTOM.</p>
            </div>

            <div class="dashboard-date">
                <!-- Data de hoje -->
                <strong><?php echo "". date("d/m/Y");?></strong>
                <span>Atualização do painel</span>
            </div>
        </section>

        <!-- Indicadores-->
        <section class="dashboard-stats">

            <article class="dashboard-stat">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2" />
                        <path d="M3 10h18" />
                    </svg>
                </div>
                <div class="stat-info">
                    <span>Projetos cadastrados</span>
                    <strong><?=$cont_projetos["total"]?></strong>
                </div>
            </article>

            <article class="dashboard-stat">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 6v6l4 2" />
                    </svg>
                </div>
                <div class="stat-info">
                    <span>Em andamento</span>
                    <strong><?=$cont_projetos["andamento"]?></strong>
                </div>
            </article>

            <article class="dashboard-stat">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12l4 4L19 6" />
                    </svg>
                </div>
                <div class="stat-info">
                    <span>Concluídos</span>
                    <strong><?=$cont_projetos["concluidos"]?></strong>
                </div>
            </article>

            <article class="dashboard-stat">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 8v4" />
                        <path d="M12 16h.01" />
                        <path d="M10.3 3.9 2.5 18a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
                    </svg>
                </div>
                <div class="stat-info">
                    <span>Projetos atrasados</span>
                    <strong><?=$cont_projetos["atrasados"]?></strong>
                </div>
            </article>

        </section>
        <!-- ===== PAINEL DE INDICADORES POR PESSOA ===== -->
        <section class="painel-pessoas">

            <div class="pessoas-indicadores">

                <!-- CONCLUÍDAS -->
                <article class="indicador-pessoa concluidas">
                    <h3>Atividades concluídas</h3>

                    <ul>
                        <?php
                $temConcluidas = false;

                foreach ($indicadoresPessoas as $pessoa):
                    if ((int) $pessoa["concluidas"] > 0):
                        $temConcluidas = true;
                ?>
                        <li>
                            <span><?= htmlspecialchars($pessoa["nome"]) ?></span>
                            <strong><?= (int) $pessoa["concluidas"] ?></strong>
                        </li>
                        <?php
                    endif;
                endforeach;

                if (!$temConcluidas):
                ?>
                        <li class="sem-indicador">Nenhuma atividade concluída.</li>
                        <?php endif; ?>
                    </ul>
                </article>

                <!-- EM ANDAMENTO -->
                <article class="indicador-pessoa andamento">
                    <h3>Atividades em andamento</h3>

                    <ul>
                        <?php
                        $temAndamento = false;

                        foreach ($indicadoresPessoas as $pessoa):
                            if ((int) $pessoa["andamento"] > 0):
                                $temAndamento = true;
                        ?>
                        <li>
                            <span><?= htmlspecialchars($pessoa["nome"]) ?></span>
                            <strong><?= (int) $pessoa["andamento"] ?></strong>
                        </li>
                        <?php
                            endif;
                        endforeach;

                        if (!$temAndamento):
                ?>


                        <li class="sem-indicador">Nenhuma atividade em andamento.</li>
                        <?php endif; ?>
                    </ul>
                </article>

                <!-- PENDENTES -->
                <article class="indicador-pessoa pendente">
                    <h3>Atividades pendentes</h3>

                    <ul>
                        <?php
                        $temPendente = false;

                        foreach ($indicadoresPessoas as $pessoa):
                            if ((int) $pessoa["pendentes"] > 0):
                                $temPendente = true;
                        ?>
                        <li>
                            <span><?= htmlspecialchars($pessoa["nome"]) ?></span>
                            <strong><?= (int) $pessoa["pendentes"] ?></strong>
                        </li>
                        <?php
                            endif;
                        endforeach;

                        if (!$temPendente):
                ?>
                        <li class="sem-indicador">Nenhuma atividade pendente.</li>
                        <?php endif; ?>
                    </ul>
                </article>

                <!-- ATRASADAS -->
                <article class="indicador-pessoa atrasadas">
                    <h3>Atividades atrasadas</h3>

                    <ul>
                        <?php
                $temAtrasadas = false;

                foreach ($indicadoresPessoas as $pessoa):
                    if ((int) $pessoa["atrasadas"] > 0):
                        $temAtrasadas = true;
                ?>
                        <li>
                            <span><?= htmlspecialchars($pessoa["nome"]) ?></span>
                            <strong><?= (int) $pessoa["atrasadas"] ?></strong>
                        </li>
                        <?php
                    endif;
                endforeach;

                if (!$temAtrasadas):
                ?>
                        <li class="sem-indicador">Nenhuma atividade atrasada.</li>
                        <?php endif; ?>
                    </ul>
                </article>

            </div>
        </section>
        <section class="painel-graficos">

            <div class="section-title">

                <div>
                    <h2>Atividades por responsável</h2>
                </div>
            </div>

            <div class="graficos-pessoas" id="graficosPessoas"></div>

        </section>

        <!-- Lista de projetos -->
        <section>
            <div class="filtros-atividades">
                <div>
                    <label for="pesquisaAtividades">Pesquisar</label>
                    <input type="text" id="pesquisaAtividades" placeholder="Projeto, tarefa ou subtarefa...">
                </div>
                <div>
                    <label for="filtroStatus">Status</label>
                    <select id="filtroStatus">
                        <option value="">Todos</option>
                        <option value="pendente">Pendente</option>
                        <option value="andamento">Em andamento</option>
                        <option value="concluido">Concluída</option>
                    </select>
                </div>

                <div>
                    <label for="filtroResponsavel">Responsável</label>
                    <select id="filtroResponsavel">
                        <option value="">Todos</option>

                        <?php while ($pessoaFiltro = mysqli_fetch_assoc($pessoasFiltro)): ?>
                        <option value="<?= (int) $pessoaFiltro['cod_pessoa'] ?>">
                            <?= htmlspecialchars($pessoaFiltro['nome'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <?php
                    $filtro_ano = $_GET["ano"] ?? "todos";

                    // Busca os anos disponíveis no banco.
                    $sqlAnos = "
                        SELECT DISTINCT YEAR(data_prazo) AS ano
                        FROM projetos
                        WHERE data_prazo IS NOT NULL
                        AND data_prazo != '2000-02-20'
                        ORDER BY ano DESC
                    ";

                    $resultadoAnos = mysqli_query($conn, $sqlAnos);
                    ?>

                    <select name="ano" id="filtroAno">
                        <option value="todos" <?= $filtro_ano == "todos" ? "selected" : "" ?>>
                            Todos os anos
                        </option>

                        <?php while ($linhaAno = mysqli_fetch_assoc($resultadoAnos)) { ?>
                        <option value="<?= $linhaAno['ano'] ?>"
                            <?= $filtro_ano == $linhaAno['ano'] ? "selected" : "" ?>>
                            <?= $linhaAno['ano'] ?>
                        </option>
                        <?php } ?>

                        <option value="Prazo a revisar" <?= $filtro_ano == "revisar" ? "selected" : "" ?>>
                            Prazo a revisar
                        </option>
                    </select>

                <button type="button" id="limparFiltros">Limpar filtros</button>
            </div>
            <div class="section-title">
                <div>
                    <h2>Projetos em destaque</h2>
                </div>
            </div>

            <?php
            $ano_atual = null;
            $secao_aberta = false;
            ?>

            <!-- ============================================================
                     CARD DE PROJETO (repetir um <details> para cada projeto)
                     O <details> abre e fecha sozinho, sem JavaScript.

                     Pontos que mudam de projeto para projeto:
                       - nome, responsável, prazo e status do projeto
                       - classe "active" do status (só quando "Em andamento")
                       - progresso: o número (%) e o width da barra
                       - contador "X de Y tarefas"
                       - a lista de tarefas

                     Classes da etiqueta (badge) de cada tarefa:
                       done = Concluída | progress = Em andamento
                       pending = Pendente | late = Atrasada
                       (na tarefa concluída, o <li> também leva a classe "done")
                     ============================================================ -->
            <?php
                $sql = "SELECT * FROM projetos
                        ORDER BY
                            CASE
                                WHEN data_prazo IS NULL OR data_prazo = '2000-02-20' THEN 1
                                ELSE 0
                            END,
                            YEAR(data_prazo) DESC,
                            data_prazo ASC";
                if ($projetos = mysqli_query($conn, $sql)) {
                    while ($linha = mysqli_fetch_assoc($projetos)) {
                        $id = (int) $linha["id_projeto"];
                        $nome = htmlspecialchars($linha["nome"]);
                        // Identifica o ano do prazo do projeto.
                        $prazo_original = $linha["data_prazo"] ?? "";

                        if (
                            empty($prazo_original) ||
                            $prazo_original == "2000-02-20" ||
                            !strtotime($prazo_original)
                        ) {
                            $ano_projeto = "Prazo a revisar";
                        } else {
                            $ano_projeto = date("Y", strtotime($prazo_original));
                        }
                        
                        // Aplica o filtro de ano selecionado.
                        if ($filtro_ano != "todos" && $filtro_ano != $ano_projeto) {
                            continue;
                        }

                        $status_original = $linha["status"];

                        $nomesStatusProjeto = [
                            "pendente" => "Pendente",
                            "andamento" => "Em andamento",
                            "concluido" => "Concluído"
                        ];

                        $status = htmlspecialchars(
                            $nomesStatusProjeto[$status_original] ?? $status_original,
                            ENT_QUOTES,
                            "UTF-8"
                        );

                        $prazo = htmlspecialchars($linha["data_prazo"] ?? "");
                        

                        if ($linha["status"] != "concluido") {
                            // Abre uma nova seção quando o ano do prazo mudar.
                            if ($ano_projeto != $ano_atual) {

                                // Fecha a seção anterior.
                                if ($secao_aberta) {
                                    echo "</div></section>";
                                }

                                $ano_atual = $ano_projeto;
                                $secao_aberta = true;

                                echo "
                                    <section class='project-year-section'>
                                        <div class='section-title'>
                                            <h2>$ano_projeto</h2>
                                        </div>

                                        <div class='projects-grid'>
                                ";
                            }
                            $classe_status_projeto = ($status_original == "andamento") ? "project-status active" : "project-status";

                            // Busca as tarefas do projeto.
                            $tarefa_dados = "SELECT * FROM tarefas WHERE id_projeto = $id ORDER BY id_tarefa";
                            if ($tarefa = mysqli_query($conn, $tarefa_dados)) {
                                // ===== CALCULAR PROGRESSO DO PROJETO =====
                                $sqlProgresso = "
                                    SELECT
                                        COUNT(*) AS total_tarefas,
                                        SUM(progresso = 100) AS tarefas_concluidas,
                                        AVG(progresso) AS porcentagem
                                    FROM (
                                        SELECT
                                            t.id_tarefa,

                                            CASE
                                                -- Se tiver subtarefas, calcula o progresso por elas.
                                                WHEN COUNT(s.id_subtarefa) > 0 THEN
                                                    (
                                                        SUM(CASE WHEN s.status = 'concluido' THEN 1 ELSE 0 END)
                                                        / COUNT(s.id_subtarefa)
                                                    ) * 100

                                                -- Se não tiver subtarefas, considera o status da tarefa.
                                                ELSE
                                                    CASE
                                                        WHEN t.status = 'concluido' THEN 100
                                                        ELSE 0
                                                    END
                                            END AS progresso

                                        FROM tarefas t

                                        LEFT JOIN subtarefas s
                                            ON s.id_tarefa = t.id_tarefa

                                        WHERE t.id_projeto = $id

                                        GROUP BY t.id_tarefa, t.status
                                    ) AS atividades
                                ";

                                $resultadoProgresso = mysqli_query($conn, $sqlProgresso);

                                $dadosProgresso = mysqli_fetch_assoc($resultadoProgresso);

                                $total_tarefas = (int) ($dadosProgresso["total_tarefas"] ?? 0);
                                $tarefas_concluidas = (int) ($dadosProgresso["tarefas_concluidas"] ?? 0);
                                $porcentagem = round((float) ($dadosProgresso["porcentagem"] ?? 0), 2);

                                echo "<details class='project-card'>
                                    <summary class='project-summary'>
                                        <div class='project-card-header'>
                                            <div>
                                                <h3>$nome</h3>
                                            </div>
                                            <span class='$classe_status_projeto'>$status</span>
                                        </div>
                                        <div class='project-progress'>
                                            <div class='progress-info'>
                                                <span>Progresso do projeto</span>
                                                <strong>$porcentagem%</strong>
                                            </div>
                                            <div class='progress-bar'>
                                                <i style='width: $porcentagem%'></i>
                                            </div>
                                        </div>
                                        <div class='project-footer'>
                                            <span><strong>Prazo:</strong> $prazo</span>
                                            <span class='project-toggle'>
                                                $tarefas_concluidas de $total_tarefas tarefas
                                                <svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2'
                                                    stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>
                                                    <path d='M6 9l6 6 6-6' />
                                                </svg>
                                            </span>
                                        </div>
                                    </summary>
                                    <div class='project-tasks'>";

                                if ($total_tarefas > 0) {
                                    echo "<h4>Tarefas do projeto</h4><ul class='tasks'>";

                                    while ($linhat = mysqli_fetch_assoc($tarefa)) {
                                        $id_tarefa = (int) $linhat["id_tarefa"];
                                        $nome_tarefa = htmlspecialchars($linhat["nome"]);
                                        // Busca os responsáveis da tarefa.
                                        $sqlResponsaveisTarefa = "
                                            SELECT p.cod_pessoa, p.nome
                                            FROM tarefas_responsaveis tr
                                            INNER JOIN pessoas p
                                                ON p.cod_pessoa = tr.cod_pessoa
                                            WHERE tr.id_tarefa = $id_tarefa
                                            ORDER BY p.nome
                                        ";

                                        $resultadoResponsaveisTarefa = mysqli_query($conn, $sqlResponsaveisTarefa);

                                        $nomesResponsaveisTarefa = [];
                                        $codigosResponsaveisTarefa = [];

                                        while ($responsavel = mysqli_fetch_assoc($resultadoResponsaveisTarefa)) {
                                            $nomesResponsaveisTarefa[] = htmlspecialchars(
                                                $responsavel["nome"],
                                                ENT_QUOTES,
                                                "UTF-8"
                                            );
                                            $codigosResponsaveisTarefa[] = (int) $responsavel["cod_pessoa"];
                                        }
                                        $descricao_tarefa = trim($linhat["descricao"] ?? "");
                                        $descricao_tarefa = htmlspecialchars($descricao_tarefa);
                                        $status_tarefa_original = $linhat["status"];
                                        $status_tarefa = htmlspecialchars($status_tarefa_original);
                                        $prazo_tarefa_original = $linhat["data_prazo"] ?? "";
                                        $prazo_tarefa = htmlspecialchars($prazo_tarefa_original);

                                        if ($status_tarefa_original == "concluido") {
                                            $classe_tarefa = "task done";
                                            $classe_badge = "badge done";
                                            $texto_badge = "Concluída";
                                        } elseif (!empty($prazo_tarefa_original) && $prazo_tarefa_original < $data) {
                                            $classe_tarefa = "task";
                                            $classe_badge = "badge late";
                                            $texto_badge = "Atrasada";
                                        } elseif ($status_tarefa_original == "andamento") {
                                            $classe_tarefa = "task";
                                            $classe_badge = "badge progress";
                                            $texto_badge = "Em andamento";
                                        } else {
                                            $classe_tarefa = "task";
                                            $classe_badge = "badge pending";
                                            $texto_badge = "Pendente";
                                        }
                                        // Verifica se a tarefa possui subtarefas.
                                        $sqlTemSubtarefas = "
                                            SELECT COUNT(*) AS total
                                            FROM subtarefas
                                            WHERE id_tarefa = $id_tarefa
                                        ";

                                        $resultadoTemSubtarefas = mysqli_query($conn, $sqlTemSubtarefas);
                                        $dadosTemSubtarefas = mysqli_fetch_assoc($resultadoTemSubtarefas);

                                        $temSubtarefas = (int) $dadosTemSubtarefas["total"] > 0;

                                        $codigosTarefa = implode(",", $codigosResponsaveisTarefa);

                                        echo "<li class='$classe_tarefa'
                                            data-tipo='tarefa'
                                            data-status='$status_tarefa_original'
                                            data-responsaveis='$codigosTarefa'
                                            data-tem-subtarefas='" . ($temSubtarefas ? "1" : "0") . "'>
                                            <details class='task-details'>
                                                <summary class='task-summary'>
                                                    <span class='task-name'>$nome_tarefa</span>
                                                    <span class='task-due'>Prazo: " . ($prazo_tarefa !== "" ? $prazo_tarefa : "Não definido") . "</span>
                                                    <span class='$classe_badge'>$texto_badge</span>
                                                </summary>
                                                <div class='task-expanded'>";
                                        // Exibe os responsáveis da tarefa.
                                        if (!empty($nomesResponsaveisTarefa)) {
                                            echo "
                                                <div class='task-responsibles'>
                                                    <strong>Responsáveis:</strong>
                                                    " . implode(", ", $nomesResponsaveisTarefa) . "
                                                </div>
                                            ";
                                        }
                                        if ($descricao_tarefa !== "") {
                                            echo "<div class='task-description'><strong>Descrição:</strong><p>$descricao_tarefa</p></div>";
                                        }
                                        // Exibe o caminho do arquivo, quando existir.
                                        $caminho_tarefa = htmlspecialchars(
                                            $linhat["caminho_arquivo"] ?? "",
                                            ENT_QUOTES,
                                            "UTF-8"
                                        );

                                        if ($caminho_tarefa !== "") {
                                            echo "
                                                <div class='task-file'>
                                                    <strong>Arquivo:</strong>
                                                    <div class='file-path'>$caminho_tarefa</div>
                                                    <button type='button' class='copy-file' data-caminho='$caminho_tarefa' onclick='copiarCaminho(this)'>
                                                        Copiar caminho
                                                    </button>
                                                </div>
                                            ";
                                        }

                                        // Busca as subtarefas vinculadas à tarefa atual.
                                        $sql_subtarefas = "SELECT * FROM subtarefas WHERE id_tarefa = $id_tarefa ORDER BY id_subtarefa";
                                        $consulta_subtarefas = mysqli_query($conn, $sql_subtarefas);

                                        if ($consulta_subtarefas && mysqli_num_rows($consulta_subtarefas) > 0) {
                                            echo "<div class='subtasks-panel'>
                                                <h5>Subtarefas</h5>
                                                <ul class='subtasks-list'>";

                                            while ($linha_sub = mysqli_fetch_assoc($consulta_subtarefas)) {
                                                $nome_sub = htmlspecialchars($linha_sub["nome"]);
                                                $id_subtarefa = (int) $linha_sub["id_subtarefa"];
                                                // Busca os responsáveis da subtarefa.
                                                $sqlResponsaveisSub = "
                                                    SELECT p.cod_pessoa, p.nome
                                                    FROM subtarefas_responsaveis sr
                                                    INNER JOIN pessoas p
                                                        ON p.cod_pessoa = sr.cod_pessoa
                                                    WHERE sr.id_subtarefa = $id_subtarefa
                                                    ORDER BY p.nome
                                                ";

                                                $resultadoResponsaveisSub = mysqli_query($conn, $sqlResponsaveisSub);

                                                $nomesResponsaveisSub = [];
                                                $codigosResponsaveisSub = [];

                                                while ($responsavel = mysqli_fetch_assoc($resultadoResponsaveisSub)) {
                                                    $nomesResponsaveisSub[] = htmlspecialchars(
                                                        $responsavel["nome"],
                                                        ENT_QUOTES,
                                                        "UTF-8"
                                                    );
                                                    $codigosResponsaveisSub[] = (int) $responsavel["cod_pessoa"];
                                                }
                                                $descricao_sub = htmlspecialchars(trim($linha_sub["descricao"] ?? ""));
                                                $status_sub_original = $linha_sub["status"];
                                                $prazo_sub_original = $linha_sub["data_prazo"] ?? "";
                                                $prazo_sub = htmlspecialchars($prazo_sub_original);

                                                if ($status_sub_original == "concluido") {
                                                    $classe_badge_sub = "badge done";
                                                    $texto_badge_sub = "Concluída";
                                                } elseif (!empty($prazo_sub_original) && $prazo_sub_original < $data) {
                                                    $classe_badge_sub = "badge late";
                                                    $texto_badge_sub = "Atrasada";
                                                } elseif ($status_sub_original == "andamento") {
                                                    $classe_badge_sub = "badge progress";
                                                    $texto_badge_sub = "Em andamento";
                                                } else {
                                                    $classe_badge_sub = "badge pending";
                                                    $texto_badge_sub = "Pendente";
                                                }

                                                $codigosSubtarefa = implode(",", $codigosResponsaveisSub);

                                                echo "<li class='subtask-item'
                                                    data-tipo='subtarefa'
                                                    data-status='$status_sub_original'
                                                    data-responsaveis='$codigosSubtarefa'>
                                                    <details class='subtask-details'>
                                                        <summary class='subtask-summary'>
                                                            <span class='subtask-name'>$nome_sub</span>
                                                            <span class='subtask-due'>Prazo: " . ($prazo_sub !== "" ? $prazo_sub : "Não definido") . "</span>
                                                            <span class='$classe_badge_sub'>$texto_badge_sub</span>
                                                        </summary>";
                                                // Exibe os responsáveis da subtarefa.
                                                if (!empty($nomesResponsaveisSub)) {
                                                    echo "
                                                        <div class='subtask-responsibles'>
                                                            <strong>Responsáveis:</strong>
                                                            " . implode(", ", $nomesResponsaveisSub) . "
                                                        </div>
                                                    ";
                                                }
                                                if ($descricao_sub !== "") {
                                                    echo "<div class='subtask-description'><strong>Descrição:</strong><p>$descricao_sub</p></div>";
                                                }
                                                // Exibe o caminho do arquivo da subtarefa, quando existir.
                                                $caminho_sub = htmlspecialchars(
                                                    $linha_sub["caminho_arquivo"] ?? "",
                                                    ENT_QUOTES,
                                                    "UTF-8"
                                                );

                                                if ($caminho_sub !== "") {
                                                    echo "
                                                        <div class='subtask-file'>
                                                            <strong>Arquivo:</strong>
                                                            <div class='file-path'>$caminho_sub</div>
                                                            <button type='button' class='copy-file' data-caminho='$caminho_sub' onclick='copiarCaminho(this)'>
                                                                Copiar caminho
                                                            </button>
                                                        </div>
                                                    ";
                                                }

                                                echo "</details></li>";
                                            }

                                            echo "</ul></div>";
                                        }

                                        echo "</div></details></li>";
                                    }

                                    echo "</ul>";
                                } else {
                                    echo "<p class='sem-tarefas'>Nenhuma tarefa cadastrada neste projeto.</p>";
                                }

                                echo "</div></details>";
                            }
                        }
                    }
                }
                 ?>
            </div>
        </section>

        <!-- Rodapé -->
        <footer class="dashboard-footer">
            <span><strong>CUSTOM</strong> | Painel interno de gestão de projetos</span>
            <span>2026 &copy; CUSTOM</span>
        </footer>

    </main>
    <script>
    function copiarCaminho(botao) {
        const caminho = botao.dataset.caminho;

        // Tenta copiar pelo recurso moderno do navegador.
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(caminho)
                .then(() => {
                    botao.textContent = "Copiado!";
                    setTimeout(() => {
                        botao.textContent = "Copiar caminho";
                    }, 2000);
                })
                .catch(() => copiarAlternativo(caminho, botao));
        } else {
            copiarAlternativo(caminho, botao);
        }
    }

    function copiarAlternativo(caminho, botao) {
        const campo = document.createElement("textarea");
        campo.value = caminho;
        document.body.appendChild(campo);
        campo.select();

        const sucesso = document.execCommand("copy");
        document.body.removeChild(campo);

        if (sucesso) {
            botao.textContent = "Copiado!";
            setTimeout(() => {
                botao.textContent = "Copiar caminho";
            }, 2000);
        } else {
            alert("Não foi possível copiar o caminho.");
        }
    }
    </script>
    <script>
    // Dados recebidos do PHP.
    const nomesPessoas = <?= json_encode($nomesPessoas, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const pendentes = <?= json_encode($dadosPendentes) ?>;
    const andamento = <?= json_encode($dadosAndamento) ?>;
    const concluidas = <?= json_encode($dadosConcluidas) ?>;

    const containerGraficos = document.getElementById("graficosPessoas");

    // Cria um gráfico para cada pessoa.
    nomesPessoas.forEach((nome, indice) => {

        const valores = [
            pendentes[indice],
            andamento[indice],
            concluidas[indice]
        ];

        // Não exibe gráficos de pessoas sem atividades.
        const total = valores.reduce((soma, valor) => soma + valor, 0);

        if (total === 0) {
            return;
        }

        // Cria o card.
        const card = document.createElement("article");
        card.className = "grafico-pessoa";

        const titulo = document.createElement("h3");
        titulo.textContent = nome;

        const areaGrafico = document.createElement("div");
        areaGrafico.className = "grafico-area";

        const canvas = document.createElement("canvas");

        areaGrafico.appendChild(canvas);
        card.appendChild(titulo);
        card.appendChild(areaGrafico);
        containerGraficos.appendChild(card);

        // Monta o gráfico de rosca.
        new Chart(canvas, {
            type: "doughnut",

            data: {
                labels: [
                    "Pendentes",
                    "Em andamento",
                    "Concluídas"
                ],

                datasets: [{
                    data: valores,
                    backgroundColor: [
                        "#d9a806",
                        "#0c00ad",
                        "#005212"
                    ],
                    borderWidth: 2,
                    borderColor: "#ffffff",
                    hoverOffset: 8
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        position: "bottom",

                        labels: {
                            padding: 15,
                            usePointStyle: true
                        }
                    },

                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.label + ": " + context.raw;
                            }
                        }
                    }
                },

                cutout: "65%"
            }
        });

    });
    </script>
    <script>
    const filtroStatus = document.getElementById("filtroStatus");
    const filtroResponsavel = document.getElementById("filtroResponsavel");
    const limparFiltros = document.getElementById("limparFiltros");
    const pesquisaAtividades = document.getElementById("pesquisaAtividades");
    const filtroAno = document.getElementById("filtroAno");

    function aplicarFiltros() {
        const statusSelecionado = filtroStatus.value;
        const responsavelSelecionado = filtroResponsavel.value;
        const textoPesquisa = pesquisaAtividades.value.toLowerCase().trim();

        // Percorre os projetos.
        document.querySelectorAll(".project-card").forEach(projeto => {
            const tarefas = projeto.querySelectorAll(
                ".project-tasks > ul.tasks > li.task"
            );

            let possuiAtividadeVisivel = false;

            tarefas.forEach(tarefa => {
                const temSubtarefas = tarefa.dataset.temSubtarefas === "1";
                const nomeProjeto = projeto.querySelector("h3").textContent.toLowerCase();
                const projetoCorresponde = nomeProjeto.includes(textoPesquisa);

                if (temSubtarefas) {
                    // A tarefa principal serve apenas como agrupadora.
                    // Quem será filtrada é cada subtarefa.
                    let possuiSubtarefaVisivel = false;

                    tarefa.querySelectorAll(".subtask-item").forEach(subtarefa => {
                        const status = subtarefa.dataset.status;
                        const responsaveis = subtarefa.dataset.responsaveis
                            .split(",")
                            .filter(codigo => codigo !== "");

                        const correspondeStatus = !statusSelecionado || status ===
                            statusSelecionado;

                        const correspondeResponsavel = !responsavelSelecionado ||
                            responsaveis.includes(responsavelSelecionado);

                        const nomeSubtarefa = subtarefa.querySelector("summary").textContent
                            .toLowerCase();

                        const correspondePesquisa = !textoPesquisa ||
                            projetoCorresponde ||
                            nomeSubtarefa.includes(textoPesquisa) ||
                            tarefa.querySelector("summary").textContent.toLowerCase().includes(
                                textoPesquisa);

                        const corresponde =
                            correspondeStatus &&
                            correspondeResponsavel &&
                            correspondePesquisa;

                        subtarefa.hidden = !corresponde;

                        if (corresponde) {
                            possuiSubtarefaVisivel = true;
                            subtarefa.querySelector("details")?.setAttribute("open", "");
                        }

                    });

                    tarefa.hidden = !possuiSubtarefaVisivel;

                    if (possuiSubtarefaVisivel) {
                        possuiAtividadeVisivel = true;
                        tarefa.querySelector("details")?.setAttribute("open", "");
                    }

                } else {
                    // Tarefa sem subtarefas é filtrada normalmente.
                    const status = tarefa.dataset.status;
                    const responsaveis = tarefa.dataset.responsaveis
                        .split(",")
                        .filter(codigo => codigo !== "");

                    const correspondeStatus = !statusSelecionado || status === statusSelecionado;

                    const correspondeResponsavel = !responsavelSelecionado ||
                        responsaveis.includes(responsavelSelecionado);

                    const nomeTarefa = tarefa.querySelector("summary").textContent.toLowerCase();

                    const correspondePesquisa = !textoPesquisa ||
                        projetoCorresponde ||
                        nomeTarefa.includes(textoPesquisa);

                    const corresponde =
                        correspondeStatus &&
                        correspondeResponsavel &&
                        correspondePesquisa;

                    tarefa.hidden = !corresponde;

                    if (corresponde) {
                        possuiAtividadeVisivel = true;
                        tarefa.querySelector("details")?.setAttribute("open", "");
                    }
                }
            });

            /// Esconde projetos que não possuem atividades correspondentes.
            projeto.hidden = !possuiAtividadeVisivel;

            // Abre o próprio projeto (details.project-card).
            if (possuiAtividadeVisivel) {
                projeto.open = true;
            }
        });
    }

    filtroStatus.addEventListener("change", aplicarFiltros);
    filtroResponsavel.addEventListener("change", aplicarFiltros);

    limparFiltros.addEventListener("click", () => {
        pesquisaAtividades.value = "";
        filtroStatus.value = "";
        filtroResponsavel.value = "";

        // Remove o filtro de ano da URL e recarrega a página.
        const url = new URL(window.location.href);
        url.searchParams.delete("ano");

        window.location.href = url.pathname;
    });
    pesquisaAtividades.addEventListener("input", aplicarFiltros);

    filtroAno.addEventListener("change", function () {
    const url = new URL(window.location.href);
    url.searchParams.set("ano", this.value);
    window.location.href = url;
});
    </script>
    <script>
    const botaoTema = document.getElementById("btn-tema");

    // Recupera o tema salvo no navegador
    let tema = localStorage.getItem("tema") || "claro";

    // Aplica o tema
    function aplicarTema() {
        document.body.classList.toggle("modo-escuro", tema === "escuro");

        botaoTema.textContent = tema === "escuro"
            ? "☀️ Modo claro"
            : "🌙 Modo escuro";
    }

    // Alterna entre claro e escuro
    botaoTema.addEventListener("click", function () {
        tema = tema === "claro" ? "escuro" : "claro";

        localStorage.setItem("tema", tema);

        aplicarTema();
    });

    // Aplica o tema ao abrir a página
    aplicarTema();
</script>
</body>

</html>