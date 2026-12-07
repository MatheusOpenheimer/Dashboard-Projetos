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
            &#x263E Modo escuro
        </button>
    </header>
    <?php 
    require "conexao.php";
    date_default_timezone_set("America/Sao_Paulo");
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
                -- Tarefas diretas de projetos que não possuem subtarefas
                SELECT
                    tr.cod_pessoa,
                    t.status
                FROM tarefas t
                INNER JOIN projetos pr
                    ON pr.id_projeto = t.id_projeto
                    AND pr.ativo = 1
                INNER JOIN tarefas_responsaveis tr
                    ON tr.id_tarefa = t.id_tarefa
                WHERE t.id_subprojeto IS NULL
                    AND NOT EXISTS (
                        SELECT 1
                        FROM subtarefas s
                        WHERE s.id_tarefa = t.id_tarefa
                    )

                UNION ALL

                -- Subtarefas de tarefas diretas dos projetos
                SELECT
                    sr.cod_pessoa,
                    s.status
                FROM subtarefas s
                INNER JOIN tarefas t
                    ON t.id_tarefa = s.id_tarefa
                    AND t.id_subprojeto IS NULL
                INNER JOIN projetos pr
                    ON pr.id_projeto = t.id_projeto
                    AND pr.ativo = 1
                INNER JOIN subtarefas_responsaveis sr
                    ON sr.id_subtarefa = s.id_subtarefa

                UNION ALL

                -- Tarefas de subprojetos que não possuem subtarefas
                SELECT
                    tr.cod_pessoa,
                    t.status
                FROM tarefas t
                INNER JOIN subprojetos sp
                    ON sp.id_subprojeto = t.id_subprojeto
                    AND sp.ativo = 1
                INNER JOIN projetos pr
                    ON pr.id_projeto = sp.id_projeto
                    AND pr.ativo = 1
                INNER JOIN tarefas_responsaveis tr
                    ON tr.id_tarefa = t.id_tarefa
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM subtarefas s
                    WHERE s.id_tarefa = t.id_tarefa
                )

                UNION ALL

                -- Subtarefas de tarefas dos subprojetos
                SELECT
                    sr.cod_pessoa,
                    s.status
                FROM subtarefas s
                INNER JOIN tarefas t
                    ON t.id_tarefa = s.id_tarefa
                INNER JOIN subprojetos sp
                    ON sp.id_subprojeto = t.id_subprojeto
                    AND sp.ativo = 1
                INNER JOIN projetos pr
                    ON pr.id_projeto = sp.id_projeto
                    AND pr.ativo = 1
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
            $nomesPessoas[] = strtok(trim($pessoa["nome"]), " ");
            $dadosPendentes[] = (int) $pessoa["pendentes"];
            $dadosAndamento[] = (int) $pessoa["andamento"];
            $dadosConcluidas[] = (int) $pessoa["concluidas"];
        }
    }


    // CONSULTA BASE: PROJETOS SEM SUBPROJETOS + TODOS OS SUBPROJETOS
        $base_itens = "
            -- Projetos que não possuem subprojetos
            SELECT
                p.status,
                p.data_prazo,
                p.ativo
            FROM projetos p
            WHERE NOT EXISTS (
                SELECT 1
                FROM subprojetos s
                WHERE s.id_projeto = p.id_projeto
            )

            UNION ALL

            -- Subprojetos: o estado do pai tem prioridade
            SELECT
                CASE
                    WHEN p.ativo = 0 THEN p.status
                    ELSE s.status
                END AS status,

                s.data_prazo,

                CASE
                    WHEN p.ativo = 0 THEN 0
                    ELSE s.ativo
                END AS ativo

            FROM subprojetos s
            INNER JOIN projetos p
                ON p.id_projeto = s.id_projeto
        ";


    # CONTAR PROJETOS E SUBPROJETOS CADASTRADOS
    $cad = "
        SELECT COUNT(*) AS totalP
        FROM ($base_itens) AS unidades
    ";

    $total_tela = 0;
    if ($contar_p = mysqli_query($conn, $cad)) {
        $totalP = mysqli_fetch_assoc($contar_p);
        $total_tela = $totalP["totalP"] ?? "00";
    }


    # CONTAR PROJETOS E SUBPROJETOS INATIVOS
    $cont_NV = "
        SELECT COUNT(*) AS total
        FROM ($base_itens) AS unidades
        WHERE ativo = 0 AND status = 'nao_viavel'
    ";

    $total_tela_NV = 0;
    if ($projetos_NV = mysqli_query($conn, $cont_NV)) {
        $total_NV = mysqli_fetch_assoc($projetos_NV);
        $total_tela_NV = $total_NV["total"] ?? "00";
    }

    $cont_pausados = "
        SELECT COUNT(*) AS total
        FROM ($base_itens) AS unidades
        WHERE ativo = 0 AND status <> 'nao_viavel'
    ";

    $total_tela_pausados = 0;
    if ($projetos_pausados = mysqli_query($conn, $cont_pausados)) {
        $total_pausados = mysqli_fetch_assoc($projetos_pausados);
        $total_tela_pausados = $total_pausados["total"] ?? "00";
    }


    # CONTAR PROJETOS E SUBPROJETOS ATIVOS
    $cont = "
        SELECT
            SUM(status <> 'concluido') AS total,
            SUM(status = 'andamento') AS andamento,
            SUM(status = 'concluido') AS concluidos,
            SUM(status = 'pendente') AS pendentes,
            SUM(data_prazo < '$data' AND status <> 'concluido') AS atrasados
        FROM ($base_itens) AS unidades
        WHERE ativo = 1
    ";

    if ($dados = mysqli_query($conn, $cont)) {
        $cont_projetos = mysqli_fetch_assoc($dados);
    } else {
        $cont_projetos = [
            "total" => 0,
            "andamento" => 0,
            "concluidos" => 0,
            "pendentes" => 0,
            "atrasados" => 0
        ];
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
                -- Tarefas diretas de projetos sem subtarefas
                SELECT
                    tr.cod_pessoa,
                    t.status,
                    t.data_prazo
                FROM tarefas t
                INNER JOIN projetos pr
                    ON pr.id_projeto = t.id_projeto
                    AND pr.ativo = 1
                INNER JOIN tarefas_responsaveis tr
                    ON tr.id_tarefa = t.id_tarefa
                WHERE t.id_subprojeto IS NULL
                    AND NOT EXISTS (
                        SELECT 1
                        FROM subtarefas s
                        WHERE s.id_tarefa = t.id_tarefa
                    )

                UNION ALL

                -- Subtarefas de tarefas diretas
                SELECT
                    sr.cod_pessoa,
                    s.status,
                    s.data_prazo
                FROM subtarefas s
                INNER JOIN tarefas t
                    ON t.id_tarefa = s.id_tarefa
                    AND t.id_subprojeto IS NULL
                INNER JOIN projetos pr
                    ON pr.id_projeto = t.id_projeto
                    AND pr.ativo = 1
                INNER JOIN subtarefas_responsaveis sr
                    ON sr.id_subtarefa = s.id_subtarefa

                UNION ALL

                -- Tarefas dos subprojetos sem subtarefas
                SELECT
                    tr.cod_pessoa,
                    t.status,
                    t.data_prazo
                FROM tarefas t
                INNER JOIN subprojetos sp
                    ON sp.id_subprojeto = t.id_subprojeto
                    AND sp.ativo = 1
                INNER JOIN projetos pr
                    ON pr.id_projeto = sp.id_projeto
                    AND pr.ativo = 1
                INNER JOIN tarefas_responsaveis tr
                    ON tr.id_tarefa = t.id_tarefa
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM subtarefas s
                    WHERE s.id_tarefa = t.id_tarefa
                )

                UNION ALL

                -- Subtarefas dos subprojetos
                SELECT
                    sr.cod_pessoa,
                    s.status,
                    s.data_prazo
                FROM subtarefas s
                INNER JOIN tarefas t
                    ON t.id_tarefa = s.id_tarefa
                INNER JOIN subprojetos sp
                    ON sp.id_subprojeto = t.id_subprojeto
                    AND sp.ativo = 1
                INNER JOIN projetos pr
                    ON pr.id_projeto = sp.id_projeto
                    AND pr.ativo = 1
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
                <strong><?php echo "". date("d/m/Y") . " " . date("H:i");?></strong>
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
                    <strong><?=$total_tela?></strong>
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
                    <span> Projetos concluídos</span>
                    <strong><?=$cont_projetos["concluidos"]?></strong>
                </div>
            </article>

            <article class="dashboard-stat">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="9" />
                        <path d="m9 9 6 6M15 9l-6 6" />
                    </svg>
                </div>
                <div class="stat-info">
                    <span>Projetos não viáveis</span>
                    <strong><?=$total_tela_NV?></strong>
                </div>
            </article>
            <article class="dashboard-stat">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
                        <path d="M6 3L20 12L6 21Z" />
                    </svg>
                </div>
                <div class="stat-info">
                    <span>Projetos pausados</span>
                    <strong><?=$total_tela_pausados?></strong>
                </div>
            </article>



            <article class="dashboard-stat">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2" />
                        <path d="M3 10h18" />
                    </svg>
                </div>
                <div class="stat-info">
                    <span>Projetos ativos</span>
                    <strong><?=$cont_projetos["total"]?></strong>
                </div>
            </article>

            <article class="dashboard-stat">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                        <path d="M21 3v6h-6" />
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
                        <path d="M5 3h14" />
                        <path d="M5 21h14" />
                        <path d="M7 3v4a5 5 0 0 0 2 4l3 1-3 1a5 5 0 0 0-2 4v4" />
                        <path d="M17 3v4a5 5 0 0 1-2 4l-3 1 3 1a5 5 0 0 1 2 4v4" />
                    </svg>
                </div>
                <div class="stat-info">
                    <span>Pendentes</span>
                    <strong><?=$cont_projetos["pendentes"]?></strong>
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
                    <span>Atrasados</span>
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
                            <span><?= htmlspecialchars(strtok(trim($pessoa["nome"]), " ")) ?></span>
                            <strong><?= (int) $pessoa["concluidas"] ?></strong>
                        </li>
                        <?php
                    endif;
                endforeach;

                if (!$temConcluidas):
                ?>
                        <li class="sem-indicador">Nenhuma atividade concluída com responsável.</li>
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
                            <span><?= htmlspecialchars(strtok(trim($pessoa["nome"]), " ")) ?></span>
                            <strong><?= (int) $pessoa["andamento"] ?></strong>
                        </li>
                        <?php
                            endif;
                        endforeach;

                        if (!$temAndamento):
                ?>


                        <li class="sem-indicador">Nenhuma atividade em andamento com responsável.</li>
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
                            <span><?= htmlspecialchars(strtok(trim($pessoa["nome"]), " ")) ?></span>
                            <strong><?= (int) $pessoa["pendentes"] ?></strong>
                        </li>
                        <?php
                            endif;
                        endforeach;

                        if (!$temPendente):
                ?>
                        <li class="sem-indicador">Nenhuma atividade pendente com responsável.</li>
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
                            <span><?= htmlspecialchars(strtok(trim($pessoa["nome"]), " ")) ?></span>
                            <strong><?= (int) $pessoa["atrasadas"] ?></strong>
                        </li>
                        <?php
                    endif;
                endforeach;

                if (!$temAtrasadas):
                ?>
                        <li class="sem-indicador">Nenhuma atividade atrasada com responsável.</li>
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

            <div class="grafico-responsaveis">
                <canvas id="graficoAtividadesResponsaveis"></canvas>
            </div>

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
                        <option value="atrasado">Atrasados</option>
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
                        AND ativo = 1
                        ORDER BY ano DESC
                    ";

                    $resultadoAnos = mysqli_query($conn, $sqlAnos);
                    ?>

                <select name="ano" id="filtroAno">
                    <option value="todos" <?= $filtro_ano == "todos" ? "selected" : "" ?>>
                        Todos os anos
                    </option>

                    <?php while ($linhaAno = mysqli_fetch_assoc($resultadoAnos)) { ?>
                    <option value="<?= $linhaAno['ano'] ?>" <?= $filtro_ano == $linhaAno['ano'] ? "selected" : "" ?>>
                        <?= $linhaAno['ano'] ?>
                    </option>
                    <?php } ?>

                    <option value="Prazo a revisar" <?= $filtro_ano == "Prazo a revisar" ? "selected" : "" ?>>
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
                WHERE ativo = 1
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
                        $prazo_alterar = explode("-", $prazo);
                        $prazo = $prazo_alterar[2] . "-" . $prazo_alterar[1] . "-" . $prazo_alterar[0];
                        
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
                            $classe_status_projeto = match ($status_original) {
                                "andamento" => "project-status active",
                                "concluido" => "project-status completed",
                                default => "project-status"
                            };

                            // Verifica se o projeto está atrasado.
                            if (
                                $status_original != "concluido" &&
                                !empty($prazo_original) &&
                                $prazo_original < date("Y-m-d")
                            ) {
                                $status = "Atrasado";
                                $classe_status_projeto = "project-status atrasado";
                            } 
                            
                            #SUBPROJETO
                            $subp = "SELECT * FROM subprojetos WHERE id_projeto = $id AND ativo = 1";
                            if ($subp_dados = mysqli_query($conn, $subp)){
                                if (!empty(mysqli_num_rows($subp_dados))) {

                                    // Calcula o progresso geral do projeto considerando as tarefas de todos os subprojetos.
                                    $sqlProgressoProjeto = "
                                                        SELECT
                                                            COUNT(*) AS total_tarefas,
                                                            SUM(progresso = 100) AS tarefas_concluidas,
                                                            AVG(progresso) AS porcentagem
                                                        FROM (
                                                            SELECT
                                                                t.id_tarefa,
                                                                CASE
                                                                    WHEN COUNT(s.id_subtarefa) > 0 THEN
                                                                        (
                                                                            SUM(CASE WHEN s.status = 'concluido' THEN 1 ELSE 0 END)
                                                                            / COUNT(s.id_subtarefa)
                                                                        ) * 100
                                                                    ELSE
                                                                        CASE
                                                                            WHEN t.status = 'concluido' THEN 100
                                                                            ELSE 0
                                                                        END
                                                                END AS progresso
                                                            FROM tarefas t
                                                            INNER JOIN subprojetos sp
                                                                ON sp.id_subprojeto = t.id_subprojeto
                                                            LEFT JOIN subtarefas s
                                                                ON s.id_tarefa = t.id_tarefa
                                                            WHERE sp.id_projeto = $id
                                                            AND sp.ativo = 1
                                                            GROUP BY t.id_tarefa, t.status
                                                        ) AS atividades
                                                    ";

                                    $resultadoProgressoProjeto = mysqli_query($conn, $sqlProgressoProjeto);
                                    $dadosProgressoProjeto = mysqli_fetch_assoc($resultadoProgressoProjeto);

                                    $total_tarefas_projeto = (int) ($dadosProgressoProjeto["total_tarefas"] ?? 0);
                                    $tarefas_concluidas_projeto = (int) ($dadosProgressoProjeto["tarefas_concluidas"] ?? 0);
                                    $porcentagem_projeto = round((float) ($dadosProgressoProjeto["porcentagem"] ?? 0), 2);

                                    $total_subprojetos = mysqli_num_rows($subp_dados);

                                    // Abre o cartão do projeto principal UMA ÚNICA VEZ.
                                    echo "
                                        <details class='project-card' data-status='" . htmlspecialchars($status_original, ENT_QUOTES, "UTF-8") . "'>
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
                                                        <strong>$porcentagem_projeto%</strong>
                                                    </div>
                                                    <div class='progress-bar'>
                                                        <i style='width: $porcentagem_projeto%'></i>
                                                    </div>
                                                </div>

                                                <div class='project-footer'>
                                                    <span><strong>Prazo:</strong> $prazo</span>
                                                    <span class='project-toggle'>
                                                        $tarefas_concluidas_projeto de $total_tarefas_projeto tarefas
                                                        <svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2'
                                                            stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>
                                                            <path d='M6 9l6 6 6-6' />
                                                        </svg>
                                                    </span>
                                                </div>
                                            </summary>

                                            <div class='project-tasks'>
                                                <h4>Subprojetos ($total_subprojetos)</h4>
                                                <div class='project-subprojects'>
                                    ";

                                    // Percorre os subprojetos pertencentes ao projeto principal.
                                    while ($linha_subprojeto = mysqli_fetch_assoc($subp_dados)) {
                                        $id_subprojeto = $linha_subprojeto["id_subprojeto"];
                                        $nome_subp = $linha_subprojeto["nome"];
                                        $descricao_subp = $linha_subprojeto["descricao"];
                                        $descricao_subp_html = htmlspecialchars(
                                            $descricao_subp,
                                            ENT_QUOTES,
                                            "UTF-8"
                                        );

                                        $status_subp = $linha_subprojeto["status"] ?? "";
                                        
                                        $prazo_subp_original = $linha_subprojeto["data_prazo"] ?? "";
                                        if ($prazo_subp_original != NULL) {
                                            $prazo_subp =  explode("-",  $prazo_subp_original);
                                            $data_prazo_subp =  $prazo_subp[2] . "-" . $prazo_subp[1] . "-" . $prazo_subp[0];
                                        } else {
                                            $data_prazo_subp = "Não definida";
                                        }

                                        $tarefa_dados_subp = "SELECT * FROM tarefas WHERE id_subprojeto = $id_subprojeto ORDER BY id_tarefa";
                                        if ($tarefa = mysqli_query($conn, $tarefa_dados_subp)) {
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

                                                    WHERE t.id_subprojeto = $id_subprojeto

                                                    GROUP BY t.id_tarefa, t.status
                                                ) AS atividades
                                            ";

                                            $resultadoProgresso = mysqli_query($conn, $sqlProgresso);

                                            $dadosProgresso = mysqli_fetch_assoc($resultadoProgresso);

                                            $total_tarefas = (int) ($dadosProgresso["total_tarefas"] ?? 0);
                                            $tarefas_concluidas = (int) ($dadosProgresso["tarefas_concluidas"] ?? 0);
                                            $porcentagem = round((float) ($dadosProgresso["porcentagem"] ?? 0), 2);

                                            $ativo_subp = (int) $linha_subprojeto["ativo"];

                                            $nome_subp_html = htmlspecialchars($nome_subp, ENT_QUOTES, "UTF-8");

                                            $status_subp_html = htmlspecialchars($status_subp, ENT_QUOTES, "UTF-8");

                                            if ($status_subp == "concluido") {
                                                $classe_status_subp = "badge done";
                                                $texto_status_subp = "Concluído";
                                            } elseif (!empty($prazo_subp_original) && $prazo_subp_original < $data && $status_subp != "concluido") {
                                                $classe_status_subp = "badge late";
                                                $texto_status_subp = "Atrasada";
                                            } elseif ($status_subp == "andamento") {
                                                $classe_status_subp = "badge progress";
                                                $texto_status_subp = "Em andamento";
                                             } elseif ($status_subp == "nao_viavel") {
                                                $classe_status_subp = "badge late";
                                                $texto_status_subp = "Não viável";
                                            } else {
                                                $classe_status_subp = "badge pending";
                                                $texto_status_subp = "Pendente";
                                            }

                                            echo "
                                                <details class='subproject-details'
                                                    data-status='$status_subp_html'
                                                    data-ativo='$ativo_subp'>

                                                    <summary class='subproject-summary'>
                                                        <div class='subproject-header'>
                                                            <h4>$nome_subp_html</h4>
                                                            <span class='task-due'>$data_prazo_subp<span>
                                                        </div>

                                                        <div class='subproject-progress'>
                                                            <div class='progress-info'>
                                                                <span>Progresso</span>
                                                                <strong>$porcentagem%</strong>
                                                            </div>

                                                            <div class='progress-bar'>
                                                                <i style='width: $porcentagem%'></i>
                                                            </div>
                                                        </div>

                                                        <div class='subproject-footer'>
                                                            <p>$tarefas_concluidas de $total_tarefas tarefas concluídas</p>
                                                            <span class='$classe_status_subp'>
                                                                $texto_status_subp
                                                            </span>
                                                        </div>
                                                    </summary>
                                                    <div class='subproject-description'>
                                                        <h5>Descrição do subprojeto</h5>
                                                        <p>" . (
                                                            $descricao_subp_html !== ""
                                                                ? nl2br($descricao_subp_html)
                                                                : "Nenhuma descrição cadastrada."
                                                        ) . "</p>
                                                    </div>

                                                    <div class='subproject-content'>
                                            ";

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
                                                    } // fim while ($responsavel): responsáveis da tarefa
                                                    $descricao_tarefa = trim($linhat["descricao"] ?? "");
                                                    $descricao_tarefa = htmlspecialchars($descricao_tarefa);
                                                    $status_tarefa_original = $linhat["status"];
                                                    $prazo_tarefa_original = $linhat["data_prazo"] ?? "";
                                                    $prazo_tarefa = htmlspecialchars($prazo_tarefa_original);

                                                    
                                                    if (!empty($prazo_tarefa)){
                                                        $prazo_alterar_tarefa = explode("-", $prazo_tarefa);
                                                        $prazo_tarefa = $prazo_alterar_tarefa[2] . "-" . $prazo_alterar_tarefa[1] . "-" . $prazo_alterar_tarefa[0];
                                                    }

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
                                                    } // fim if: tarefa possui responsáveis
                                                    if ($descricao_tarefa !== "") {
                                                        echo "<div class='task-description'><strong>Descrição:</strong><p>$descricao_tarefa</p></div>";
                                                    } // fim if: tarefa possui descrição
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
                                                    } // fim if: tarefa possui arquivo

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
                                                            } // fim while ($responsavel): responsáveis da subtarefa
                                                            $descricao_sub = htmlspecialchars(trim($linha_sub["descricao"] ?? ""));
                                                            $status_sub_original = $linha_sub["status"];
                                                            $prazo_sub_original = $linha_sub["data_prazo"] ?? "";
                                                            $prazo_sub = htmlspecialchars($prazo_sub_original);

                                                            if (!empty($prazo_sub)){
                                                                $prazo_alterar_sub = explode("-", $prazo_sub);
                                                                $prazo_sub = $prazo_alterar_sub[2] . "-" . $prazo_alterar_sub[1] . "-" . $prazo_alterar_sub[0];
                                                            }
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
                                                            } // fim if: subtarefa possui responsáveis
                                                            if ($descricao_sub !== "") {
                                                                echo "<div class='subtask-description'><strong>Descrição:</strong><p>$descricao_sub</p></div>";
                                                            } // fim if: subtarefa possui descrição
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
                                                            } // fim if: subtarefa possui arquivo

                                                            echo "</details></li>"; // Fecha a subtarefa.
                                                        } // fim while ($linha_sub): subtarefas da tarefa

                                                        echo "</ul></div>";
                                                    } // fim if: tarefa possui subtarefas

                                                    echo "</div></details></li>"; // Fecha a tarefa.
                                                } // fim while ($linhat): tarefas do subprojeto

                                                echo "</ul>";
                                            } else {
                                                echo "<p class='sem-tarefas'>Nenhuma tarefa cadastrada neste subprojeto.</p>";
                                            } // fim if: subprojeto possui tarefas

                                            echo "</div></details>"; // Fecha o subprojeto atual.
                                        } // fim if ($tarefa): consulta das tarefas do subprojeto

                                    } // fim while ($linha_subprojeto): percorre os subprojetos

                                    // Fecha a lista de subprojetos e o cartão do projeto principal.
                                    echo "
                                                </div>
                                            </div>
                                        </details>
                                    ";

                                } else { // fim if: projeto possui subprojetos; caso contrário, usa tarefas diretas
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

                                        echo "<details class='project-card' data-status='" . htmlspecialchars($status_original, ENT_QUOTES, 'UTF-8') . "'>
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
                                                $prazo_tarefa_original = $linhat["data_prazo"] ?? "";
                                                $prazo_tarefa = htmlspecialchars($prazo_tarefa_original);

                                                
                                                if (!empty($prazo_tarefa)){
                                                    $prazo_alterar_tarefa = explode("-", $prazo_tarefa);
                                                    $prazo_tarefa = $prazo_alterar_tarefa[2] . "-" . $prazo_alterar_tarefa[1] . "-" . $prazo_alterar_tarefa[0];
                                                }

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

                                                        if (!empty($prazo_sub)){
                                                            $prazo_alterar_sub = explode("-", $prazo_sub);
                                                            $prazo_sub = $prazo_alterar_sub[2] . "-" . $prazo_alterar_sub[1] . "-" . $prazo_alterar_sub[0];
                                                        }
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
                }
                 ?>
            </div>
        </section>

        <!-- Rodapé -->
        <footer class="dashboard-footer">
            <span><strong>CUSTOM</strong> | Painel interno de gestão de projetos</span>

            <span>2026 &copy; CUSTOM | <span>Desenvolvido por Matheus Openheimer</span></span>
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

    // Organiza os dados de cada pessoa.
    const pessoas = nomesPessoas.map((nome, indice) => ({
        nome: nome,
        pendentes: pendentes[indice],
        andamento: andamento[indice],
        concluidas: concluidas[indice],
        total: pendentes[indice] + andamento[indice] + concluidas[indice]
    }));

    // Remove pessoas sem atividades e ordena pela quantidade total.
    const pessoasOrdenadas = pessoas
        .filter(pessoa => pessoa.total > 0)
        .sort((a, b) => b.total - a.total);

    // Separa os dados para o Chart.js.
    const nomesOrdenados = pessoasOrdenadas.map(pessoa => pessoa.nome);
    const pendentesOrdenados = pessoasOrdenadas.map(pessoa => pessoa.pendentes);
    const andamentoOrdenados = pessoasOrdenadas.map(pessoa => pessoa.andamento);
    const concluidasOrdenadas = pessoasOrdenadas.map(pessoa => pessoa.concluidas);

    // Referência ao gráfico.
    const canvasGrafico = document.getElementById("graficoAtividadesResponsaveis");

    // Ajusta a altura conforme a quantidade de pessoas.
    const alturaGrafico = Math.max(500, nomesOrdenados.length * 45);
    canvasGrafico.parentElement.style.height = alturaGrafico + "px";

    // Cria um único gráfico de barras horizontais empilhadas.
    const graficoAtividadesResponsaveis = new Chart(canvasGrafico, {
        type: "bar",

        data: {
            labels: nomesOrdenados,

            datasets: [{
                    label: "Pendentes",
                    data: pendentesOrdenados,
                    backgroundColor: "#d9a806",
                    borderColor: "#fbff00",
                    borderWidth: 2,
                    borderRadius: 3
                },
                {
                    label: "Em andamento",
                    data: andamentoOrdenados,
                    backgroundColor: "#0300b1",
                    borderColor: "#00aeff",
                    borderWidth: 2,
                    borderRadius: 3
                },
                {
                    label: "Concluídas",
                    data: concluidasOrdenadas,
                    backgroundColor: "#00460f",
                    borderColor: "#33ff00",
                    borderWidth: 2,
                    borderRadius: 3
                }
            ]
        },

        options: {
            indexAxis: "x",
            responsive: true,
            maintainAspectRatio: false,

            interaction: {
                mode: "index",
                intersect: false
            },

            hover: {
                mode: "nearest",
                intersect: true
            },

            plugins: {
                legend: {
                    position: "top",

                    labels: {
                        color: "#333333",
                        padding: 20,
                        font: {
                            size: 24,
                            weight: "600"
                        }
                    }
                },

                tooltip: {
                    callbacks: {
                        footer: function(context) {
                            const indice = context[0].dataIndex;
                            return "Total: " + pessoasOrdenadas[indice].total;
                        }
                    }
                }
            },

            scales: {
                x: {
                    stacked: true,

                    ticks: {
                        color: "#333333",
                        maxRotation: 45,
                        minRotation: 0,
                        font: {
                            size: 32,
                            weight: "bold",
                        }
                    }
                },

                y: {
                    stacked: true,
                    beginAtZero: true,

                    ticks: {
                        precision: 0,
                        color: "#333333"
                    }
                }
            }
        }
    });

    // Atualiza as cores quando o tema é alterado.
    function atualizarCoresGraficos() {
        const corTextoGrafico = getComputedStyle(document.body)
            .getPropertyValue('--cor-texto-grafico').trim();

        graficoAtividadesResponsaveis.options.plugins.legend.labels.color = corTextoGrafico;
        graficoAtividadesResponsaveis.options.scales.x.ticks.color = corTextoGrafico;
        graficoAtividadesResponsaveis.options.scales.y.ticks.color = corTextoGrafico;

        graficoAtividadesResponsaveis.update();
    }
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

        // Percorre cada projeto.
        document.querySelectorAll(".project-card").forEach(projeto => {

            const nomeProjeto = projeto.querySelector("h3")?.textContent.toLowerCase() ?? "";

            // Verifica o status do projeto.
            const statusProjeto = projeto.dataset.status;
            const projetoAtrasado =
                projeto.querySelector(".project-status.atrasado") !== null;

            const correspondeStatusProjeto =
                !statusSelecionado ||
                (statusSelecionado === "atrasado"
                    ? projetoAtrasado
                    : statusProjeto === statusSelecionado);

            const correspondePesquisaProjeto =
                !textoPesquisa || nomeProjeto.includes(textoPesquisa);

            let possuiAtividadeVisivel = false;

            // ==========================================
            // 1. FILTRAR TAREFAS E SUBTAREFAS
            // ==========================================

            // Este seletor agora encontra tarefas diretas
            // e também tarefas que estão dentro dos subprojetos.
            const tarefas = projeto.querySelectorAll(
                ".project-tasks ul.tasks > li.task"
            );

            tarefas.forEach(tarefa => {

                const statusTarefa = tarefa.dataset.status;

                const responsaveisTarefa = (tarefa.dataset.responsaveis || "")
                    .split(",")
                    .filter(codigo => codigo !== "");

                const nomeTarefa =
                    tarefa.querySelector(".task-summary")?.textContent.toLowerCase() ?? "";

                const tarefaAtrasada =
                    tarefa.querySelector(".task-summary .badge.late") !== null;

                const correspondeStatusTarefa =
                    !statusSelecionado ||
                    (statusSelecionado === "atrasado"
                        ? tarefaAtrasada
                        : statusTarefa === statusSelecionado);

                const correspondeResponsavelTarefa =
                    !responsavelSelecionado ||
                    responsaveisTarefa.includes(responsavelSelecionado);

                const correspondePesquisaTarefa =
                    !textoPesquisa ||
                    nomeProjeto.includes(textoPesquisa) ||
                    nomeTarefa.includes(textoPesquisa);

                const tarefaCorresponde =
                    correspondeStatusTarefa &&
                    correspondeResponsavelTarefa &&
                    correspondePesquisaTarefa;

                // ==========================================
                // 2. FILTRAR SUBTAREFAS
                // ==========================================

                const subtarefas = tarefa.querySelectorAll(".subtask-item");

                let possuiSubtarefaVisivel = false;

                subtarefas.forEach(subtarefa => {

                    const statusSubtarefa = subtarefa.dataset.status;

                    const responsaveisSubtarefa = (subtarefa.dataset.responsaveis || "")
                        .split(",")
                        .filter(codigo => codigo !== "");

                    const nomeSubtarefa =
                        subtarefa.querySelector(".subtask-summary")?.textContent.toLowerCase() ?? "";

                    const subtarefaAtrasada =
                        subtarefa.querySelector(".subtask-summary .badge.late") !== null;

                    const correspondeStatusSubtarefa =
                        !statusSelecionado ||
                        (statusSelecionado === "atrasado"
                            ? subtarefaAtrasada
                            : statusSubtarefa === statusSelecionado);

                    const correspondeResponsavelSubtarefa =
                        !responsavelSelecionado ||
                        responsaveisSubtarefa.includes(responsavelSelecionado);

                    const correspondePesquisaSubtarefa =
                        !textoPesquisa ||
                        nomeProjeto.includes(textoPesquisa) ||
                        nomeTarefa.includes(textoPesquisa) ||
                        nomeSubtarefa.includes(textoPesquisa);

                    const subtarefaCorresponde =
                        correspondeStatusSubtarefa &&
                        correspondeResponsavelSubtarefa &&
                        correspondePesquisaSubtarefa;

                    subtarefa.hidden = !subtarefaCorresponde;

                    if (subtarefaCorresponde) {
                        possuiSubtarefaVisivel = true;
                        subtarefa.querySelector("details")?.setAttribute("open", "");
                    }
                });

                // A tarefa aparece se ela ou alguma subtarefa corresponder.
                const tarefaVisivel =
                    tarefaCorresponde || possuiSubtarefaVisivel;

                tarefa.hidden = !tarefaVisivel;

                if (tarefaVisivel) {
                    possuiAtividadeVisivel = true;
                    tarefa.querySelector("details")?.setAttribute("open", "");
                }
            });

            // ==========================================
            // 3. FILTRAR SUBPROJETOS
            // ==========================================

            const subprojetos = projeto.querySelectorAll(
                ".project-subprojects > .subproject-details"
            );

            let possuiSubprojetoVisivel = false;

            subprojetos.forEach(subprojeto => {

                const statusSubprojeto = subprojeto.dataset.status;

                const nomeSubprojeto =
                    subprojeto.querySelector(".subproject-summary")?.textContent.toLowerCase() ?? "";

                const descricaoSubprojeto =
                    subprojeto.querySelector(".subproject-description")?.textContent.toLowerCase() ?? "";

                const subprojetoAtrasado =
                    subprojeto.querySelector(".subproject-summary .badge.late") !== null;

                const correspondeStatusSubprojeto =
                    !statusSelecionado ||
                    (statusSelecionado === "atrasado"
                        ? subprojetoAtrasado
                        : statusSubprojeto === statusSelecionado);

                const correspondePesquisaSubprojeto =
                    !textoPesquisa ||
                    nomeProjeto.includes(textoPesquisa) ||
                    nomeSubprojeto.includes(textoPesquisa) ||
                    descricaoSubprojeto.includes(textoPesquisa);

                // Verifica se existe alguma tarefa visível dentro do subprojeto.
                const tarefasSubprojeto = subprojeto.querySelectorAll(
                    ".subproject-content ul.tasks > li.task"
                );

                let possuiTarefaVisivel = false;

                tarefasSubprojeto.forEach(tarefa => {
                    if (!tarefa.hidden) {
                        possuiTarefaVisivel = true;
                    }
                });

                // Se houver filtro de responsável, o subprojeto precisa
                // possuir pelo menos uma atividade com esse responsável.
                const correspondeResponsavelSubprojeto =
                    !responsavelSelecionado || possuiTarefaVisivel;

                const subprojetoCorresponde =
                    correspondeStatusSubprojeto &&
                    correspondePesquisaSubprojeto &&
                    correspondeResponsavelSubprojeto;

                // Também mantém o subprojeto se alguma atividade dele corresponder.
                const subprojetoVisivel =
                    subprojetoCorresponde || possuiTarefaVisivel;

                subprojeto.hidden = !subprojetoVisivel;

                if (subprojetoVisivel) {
                    possuiSubprojetoVisivel = true;

                    subprojeto.open = true;
                }
            });

            // ==========================================
            // 4. FILTRAR PROJETO PRINCIPAL
            // ==========================================

            const correspondeResponsavelProjeto =
                !responsavelSelecionado || possuiAtividadeVisivel;

            const projetoCorresponde =
                correspondeStatusProjeto &&
                correspondePesquisaProjeto &&
                correspondeResponsavelProjeto;

            // O projeto também aparece quando algum subprojeto
            // ou alguma atividade dentro dele corresponde ao filtro.
            const projetoVisivel =
                projetoCorresponde ||
                possuiAtividadeVisivel ||
                possuiSubprojetoVisivel;

            projeto.hidden = !projetoVisivel;

            if (projetoVisivel) {
                projeto.open = true;
            }
        });
    }



    filtroStatus.addEventListener("change", aplicarFiltros);
    filtroResponsavel.addEventListener("change", aplicarFiltros);
    pesquisaAtividades.addEventListener("input", aplicarFiltros);

    limparFiltros.addEventListener("click", () => {
        pesquisaAtividades.value = "";
        filtroStatus.value = "";
        filtroResponsavel.value = "";

        // Remove o filtro de ano da URL e recarrega a página.
        const url = new URL(window.location.href);
        url.searchParams.delete("ano");

        window.location.href = url.pathname;
    });

    filtroAno.addEventListener("change", function() {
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

        botaoTema.textContent = tema === "escuro" ?
            "\u{2600} Modo claro" :
            "\u{263E} Modo escuro";

        atualizarCoresGraficos();
    }

    // Alterna entre claro e escuro
    botaoTema.addEventListener("click", function() {
        tema = tema === "claro" ? "escuro" : "claro";

        localStorage.setItem("tema", tema);

        aplicarTema();
    });

    // Aplica o tema ao abrir a página
    aplicarTema();
    </script>
</body>

</html>