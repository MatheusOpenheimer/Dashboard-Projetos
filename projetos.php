<?php
require 'conexao.php';
$erro_exclusao = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['excluir_projeto'])) {
    $id_excluir = (int) $_POST['excluir_projeto'];

    if ($id_excluir > 0) {
        try {
            mysqli_begin_transaction($conn);

            $consultas = [
                "DELETE sr FROM subtarefas_responsaveis sr
                 INNER JOIN subtarefas s ON s.id_subtarefa = sr.id_subtarefa
                 INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
                 WHERE t.id_projeto = ?",

                "DELETE tr FROM tarefas_responsaveis tr
                 INNER JOIN tarefas t ON t.id_tarefa = tr.id_tarefa
                 WHERE t.id_projeto = ?",

                "DELETE s FROM subtarefas s
                 INNER JOIN tarefas t ON t.id_tarefa = s.id_tarefa
                 WHERE t.id_projeto = ?",

                "DELETE FROM tarefas WHERE id_projeto = ?",

                "DELETE FROM projetos WHERE id_projeto = ?"
            ];

            foreach ($consultas as $sql_excluir) {
                $stmt_excluir = mysqli_prepare($conn, $sql_excluir);

                if (!$stmt_excluir) {
                    throw new Exception(mysqli_error($conn));
                }

                mysqli_stmt_bind_param($stmt_excluir, "i", $id_excluir);

                if (!mysqli_stmt_execute($stmt_excluir)) {
                    throw new Exception(mysqli_stmt_error($stmt_excluir));
                }

                mysqli_stmt_close($stmt_excluir);
            }

            mysqli_commit($conn);

            header("Location: projetos.php?excluido=1");
            exit;

        } catch (Exception $e) {
            mysqli_rollback($conn);
            $erro_exclusao = "Não foi possível excluir o projeto: " . $e->getMessage();
        }
    }
}

$sql = "SELECT id_projeto, nome, data_prazo, status, critica, ativo
        FROM projetos
        ORDER BY id_projeto DESC";

$projetos = mysqli_query($conn, $sql);

function dataBrasileira($data) {
    if (empty($data) || $data === '0000-00-00') {
        return 'Não definida';
    }

    $timestamp = strtotime($data);
    return $timestamp ? date('d/m/Y', $timestamp) : 'Não definida';
}


function buscarTarefas($conn, $id, $idSubprojeto = null) {
    if ($idSubprojeto !== null) {
        $sql = "SELECT id_tarefa, nome, descricao, data_prazo, status
                FROM tarefas
                WHERE id_subprojeto = ?
                ORDER BY id_tarefa";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "i", $idSubprojeto);
    } else {
        $sql = "SELECT id_tarefa, nome, descricao, data_prazo, status
                FROM tarefas
                WHERE id_projeto = ?
                ORDER BY id_tarefa";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "i", $id);
    }

    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);

    $lista = [];

    while ($tarefa = mysqli_fetch_assoc($resultado)) {
        $idTarefa = (int) $tarefa['id_tarefa'];

        $sqlSub = "SELECT nome, descricao, data_prazo, status
                   FROM subtarefas
                   WHERE id_tarefa = ?
                   ORDER BY id_subtarefa";

        $stmtSub = mysqli_prepare($conn, $sqlSub);
        mysqli_stmt_bind_param($stmtSub, "i", $idTarefa);
        mysqli_stmt_execute($stmtSub);

        $resultadoSub = mysqli_stmt_get_result($stmtSub);

        $tarefa['subtarefas'] = [];

        while ($sub = mysqli_fetch_assoc($resultadoSub)) {
            $tarefa['subtarefas'][] = $sub;
        }

        mysqli_stmt_close($stmtSub);

        // Calcula o progresso individual da tarefa.
        if (count($tarefa['subtarefas']) > 0) {
            $totalSub = count($tarefa['subtarefas']);
            $concluidasSub = 0;

            foreach ($tarefa['subtarefas'] as $sub) {
                if ($sub['status'] === 'concluido') {
                    $concluidasSub++;
                }
            }

            $tarefa['progresso'] = ($concluidasSub / $totalSub) * 100;
        } else {
            $tarefa['progresso'] =
                $tarefa['status'] === 'concluido' ? 100 : 0;
        }

        $lista[] = $tarefa;
    }

    mysqli_stmt_close($stmt);

    return $lista;
}

function calcularProgresso($tarefas) {
    $total = count($tarefas);
    $concluidas = 0;
    $somaProgresso = 0;

    foreach ($tarefas as $tarefa) {
        $somaProgresso += $tarefa['progresso'];

        if ($tarefa['progresso'] == 100) {
            $concluidas++;
        }
    }

    return [
        'total' => $total,
        'concluidas' => $concluidas,
        'percentual' => $total > 0
            ? (int) round($somaProgresso / $total)
            : 0
    ];
}

function classeStatus($status) {
    return [
        'concluido' => 'done',
        'andamento' => 'progress',
        'pendente' => 'pending'
    ][$status] ?? 'pending';
}

function textoStatus($status) {
    return [
        'pendente' => 'Pendente',
        'andamento' => 'Em andamento',
        'concluido' => 'Concluída'
    ][$status] ?? 'Não definido';
}

?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Projetos | Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Exo+2:ital,wght@0,500;0,700;1,800&family=Public+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>

<body>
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
            <a href="projetos.php" class="nav-btn active" aria-current="page">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
                </svg>
                Projetos
            </a>
        </nav>

        <form class="search" role="search" action="projetos.php" method="get">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                aria-hidden="true">
                <circle cx="11" cy="11" r="7" />
                <path d="M20 20l-3.5-3.5" />
            </svg>
            <input type="search" id="pesquisaProjetos" name="pesquisa" placeholder="Buscar projetos"
                aria-label="Buscar projetos">
        </form>
    </header>

    <main>
        <?php if (isset($_GET['excluido'])): ?>
        <p class="mensagem-sucesso">Projeto excluído com sucesso!</p>
        <?php endif; ?>

        <?php if ($erro_exclusao !== ''): ?>
        <p class="mensagem-erro">
            <?= htmlspecialchars($erro_exclusao, ENT_QUOTES, 'UTF-8') ?>
        </p>
        <?php endif; ?>
        <div class="page-head">
            <div>
                <h1>Projetos</h1>
                <?php 
                $contagem = "SELECT COUNT(*) AS total FROM projetos";

                if ($contar_p = mysqli_query($conn, $contagem)){
                    $total = mysqli_fetch_assoc($contar_p);
                    $total_tela = $total["total"] ?? "Não conectado no Servidor";

                    echo "<p>Cadastrados: $total_tela</p>";
                }
            ?>
                <p>Acesse ou crie novos projetos.</p>
            </div>
            <a class="btn" href="criar_projeto.php">Novo projeto</a>
        </div>

        <section class="projects" aria-label="Lista de projetos">
            <?php if ($projetos && mysqli_num_rows($projetos) > 0): ?>
            <?php while ($linha = mysqli_fetch_assoc($projetos)): ?>
            <?php
                        
                        $id = (int) $linha['id_projeto'];
                        $nome = htmlspecialchars($linha['nome'] ?? '', ENT_QUOTES, 'UTF-8');
                        $data_prazo = dataBrasileira($linha['data_prazo'] ?? '');
                        $ativo = (int) ($linha['ativo'] ?? 0);
                        
                        $statusProjeto = $linha['status'] ?? '';

                        if ($statusProjeto === 'nao_viavel') {
                            $classeProjeto = 'nao-viavel';
                        } elseif ($ativo === 0) {
                            $classeProjeto = 'pausado';
                        } else {
                            $classeProjeto = '';
                        }
                        // Busca todos os subprojetos cadastrados.
                        $sql_subprojetos = "SELECT id_subprojeto, nome, status, ativo
                                            FROM subprojetos
                                            WHERE id_projeto = ?
                                            ORDER BY id_subprojeto";

                        $stmt_subprojetos = mysqli_prepare($conn, $sql_subprojetos);
                        mysqli_stmt_bind_param($stmt_subprojetos, "i", $id);
                        mysqli_stmt_execute($stmt_subprojetos);

                        $resultado_subprojetos = mysqli_stmt_get_result($stmt_subprojetos);

                        $lista_subprojetos = [];

                        while ($subprojeto = mysqli_fetch_assoc($resultado_subprojetos)) {
                           
                                $subprojeto['tarefas'] = buscarTarefas(
                                    $conn,
                                    $id,
                                    (int) $subprojeto['id_subprojeto']
                                );

                                $subprojeto['indicadores'] = calcularProgresso(
                                    $subprojeto['tarefas']
                                );

                                $lista_subprojetos[] = $subprojeto;
                            
                        }

                        mysqli_stmt_close($stmt_subprojetos);

                        // Verifica se o projeto possui subprojetos cadastrados,
                        // mesmo que todos estejam inativos.
                        $stmt_verifica = mysqli_prepare(
                            $conn,
                            "SELECT COUNT(*) AS total FROM subprojetos WHERE id_projeto = ?"
                        );

                        mysqli_stmt_bind_param($stmt_verifica, "i", $id);
                        mysqli_stmt_execute($stmt_verifica);

                        $verificacao = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_verifica));
                        $tem_subprojetos = (int) $verificacao['total'] > 0;

                        mysqli_stmt_close($stmt_verifica);

                        // Calcula o progresso geral.
                        if ($tem_subprojetos) {
                            $todasTarefas = [];

                            foreach ($lista_subprojetos as $subprojeto) {
                                $todasTarefas = array_merge(
                                    $todasTarefas,
                                    $subprojeto['tarefas']
                                );
                            }

                            $indicadores = calcularProgresso($todasTarefas);
                        } else {
                            // Projeto sem subprojetos: utiliza tarefas diretas.
                            $lista_tarefas = buscarTarefas($conn, $id);
                            $indicadores = calcularProgresso($lista_tarefas);
                        }

                        $total_tarefas = $indicadores['total'];
                        $tarefas_concluidas = $indicadores['concluidas'];
                        $percentual = $indicadores['percentual'];

                    ?>

            <article class="project <?= $classeProjeto ?>">
                <div class="project-head">
                    <div class="texto-head">
                        <h2><?= $nome ?></h2>
                        <p>Entrega final: <?= htmlspecialchars($data_prazo, ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                    <div>
                        <form method="POST" action="alterar_status.php">
                            <input type="hidden" name="id_projeto" value="<?= $id ?>">
                            <input type="hidden" name="ativo" value="<?= (int)$ativo === 1 ? 0 : 1 ?>">

                            <button type="submit" title="<?= $ativo == 1 ? 'Desativar projeto' : 'Ativar projeto' ?>"
                                class="<?= $ativo == 1 ? 'ativo' : 'pausado'?>">
                                <span>
                                    <?= $ativo == 1 ? '&#9208;' : '&#9654;' ?>
                                </span>
                            </button>
                        </form>
                    </div>
                </div>


                <div class="project-content">

                    <!-- Progresso geral do projeto -->
                    <div class="progress">
                        <div class="progress-top">
                            <span>Progresso geral</span>
                            <strong><?= $percentual ?>%</strong>
                        </div>

                        <div class="bar" role="progressbar" aria-label="Progresso do projeto" aria-valuemin="0"
                            aria-valuemax="100" aria-valuenow="<?= $percentual ?>">
                            <i style="width: <?= $percentual ?>%"></i>
                        </div>

                        <p class="progress-detail">
                            <?= $tarefas_concluidas ?> de <?= $total_tarefas ?>
                            tarefas concluídas
                        </p>
                    </div>

                    <?php if ($tem_subprojetos): ?>

                    <?php if (count($lista_subprojetos) > 0): ?>

                    <?php foreach ($lista_subprojetos as $subprojeto): ?>

                    <?php
                                    $idSub = (int) $subprojeto['id_subprojeto'];
                                    $nomeSub = htmlspecialchars(
                                        $subprojeto['nome'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );

                                    $tarefasSub = $subprojeto['tarefas'];
                                    $indicadoresSub = $subprojeto['indicadores'];
                                ?>

                    <details class="subproject-section">

                        <summary class="subproject-head">
                            <h3><?= $nomeSub ?></h3>
                        </summary>

                        <div class="progress">
                            <div class="progress-top">
                                <span>Progresso do subprojeto</span>
                                <strong>
                                    <?= $indicadoresSub['percentual'] ?>%
                                </strong>
                            </div>

                            <div class="bar" role="progressbar" aria-label="Progresso do subprojeto" aria-valuemin="0"
                                aria-valuemax="100" aria-valuenow="<?= $indicadoresSub['percentual'] ?>">
                                <i style="width: <?= $indicadoresSub['percentual'] ?>%"></i>
                            </div>

                            <p class="progress-detail">
                                <?= $indicadoresSub['concluidas'] ?>
                                de <?= $indicadoresSub['total'] ?>
                                tarefas concluídas
                            </p>
                        </div>

                        <?php if (count($tarefasSub) > 0): ?>

                        <ul class="tasks">

                            <?php foreach ($tarefasSub as $tarefa): ?>

                            <?php
                                    $nomeTarefa = htmlspecialchars(
                                        $tarefa['nome'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );

                                    $descricaoTarefa = htmlspecialchars(
                                        $tarefa['descricao'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );

                                    $prazoTarefa = dataBrasileira(
                                        $tarefa['data_prazo'] ?? ''
                                    );

                                    $statusTarefa = $tarefa['status'];
                                    $classeTarefa = classeStatus($statusTarefa);
                                ?>

                            <li class="task <?= $classeTarefa ?>">

                                <details class="task-details">

                                    <summary class="task-info">

                                        <span class="task-name">
                                            <?= $nomeTarefa ?>
                                        </span>

                                        <span class="task-due">
                                            Prazo: <?= $prazoTarefa ?>
                                        </span>

                                        <span class="badge <?= $classeTarefa ?>">
                                            <?= textoStatus($statusTarefa) ?>
                                        </span>

                                    </summary>

                                    <div class="task-extra">

                                        <?php if (!empty($descricaoTarefa)): ?>
                                        <p><?= nl2br($descricaoTarefa) ?></p>
                                        <?php endif; ?>

                                        <?php if (count($tarefa['subtarefas']) > 0): ?>

                                        <ul class="subtasks">

                                            <?php foreach ($tarefa['subtarefas'] as $sub): ?>

                                            <?php
                                                            $nomeSubTarefa = htmlspecialchars(
                                                                $sub['nome'],
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            );

                                                            $descricaoSubTarefa = htmlspecialchars(
                                                                $sub['descricao'] ?? '',
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            );

                                                            $prazoSubTarefa = dataBrasileira(
                                                                $sub['data_prazo'] ?? ''
                                                            );

                                                            $statusSubTarefa = $sub['status'];
                                                            $classeSubTarefa = classeStatus($statusSubTarefa);
                                                        ?>

                                            <li class="subtask <?= $classeSubTarefa ?>">

                                                <details>

                                                    <summary>
                                                        <span class="task-name">
                                                            <?= $nomeSubTarefa ?>
                                                        </span>

                                                        <span class="task-due">
                                                            Prazo: <?= $prazoSubTarefa ?>
                                                        </span>

                                                        <span class="badge <?= $classeSubTarefa ?>">
                                                            <?= textoStatus($statusSubTarefa) ?>
                                                        </span>
                                                    </summary>

                                                    <?php if (!empty($descricaoSubTarefa)): ?>
                                                    <p>
                                                        <?= nl2br($descricaoSubTarefa) ?>
                                                    </p>
                                                    <?php endif; ?>

                                                </details>

                                            </li>

                                            <?php endforeach; ?>

                                        </ul>

                                        <?php endif; ?>

                                    </div>

                                </details>

                            </li>

                            <?php endforeach; ?>

                        </ul>

                        <?php else: ?>

                        <p class="task-empty">
                            Nenhuma tarefa cadastrada neste subprojeto.
                        </p>

                        <?php endif; ?>

                    </details>

                    <?php endforeach; ?>

                    <?php else: ?>

                    <p class="task-empty">
                        Este projeto não possui subprojetos ativos.
                    </p>

                    <?php endif; ?>

                    <?php else: ?>

                    <!-- Projeto sem subprojetos: tarefas diretas -->
                    <ul class="tasks">

                        <?php if (count($lista_tarefas) > 0): ?>

                        <?php foreach ($lista_tarefas as $tarefa): ?>

                        <?php
                        $nomeTarefa = htmlspecialchars(
                            $tarefa['nome'],
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $descricaoTarefa = htmlspecialchars(
                            $tarefa['descricao'] ?? '',
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $prazoTarefa = dataBrasileira(
                            $tarefa['data_prazo'] ?? ''
                        );

                        $statusTarefa = $tarefa['status'];
                        $classeTarefa = classeStatus($statusTarefa);
                    ?>

                        <li class="task <?= $classeTarefa ?>">

                            <details class="task-details">

                                <summary class="task-info">

                                    <span class="task-name">
                                        <?= $nomeTarefa ?>
                                    </span>

                                    <span class="task-due">
                                        Prazo: <?= $prazoTarefa ?>
                                    </span>

                                    <span class="badge <?= $classeTarefa ?>">
                                        <?= textoStatus($statusTarefa) ?>
                                    </span>

                                </summary>

                                <div class="task-extra">

                                    <?php if (!empty($descricaoTarefa)): ?>
                                    <p><?= nl2br($descricaoTarefa) ?></p>
                                    <?php endif; ?>

                                    <?php if (count($tarefa['subtarefas']) > 0): ?>

                                    <ul class="subtasks">

                                        <?php foreach ($tarefa['subtarefas'] as $sub): ?>

                                        <?php
                                                $nomeSubTarefa = htmlspecialchars(
                                                    $sub['nome'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );

                                                $descricaoSubTarefa = htmlspecialchars(
                                                    $sub['descricao'] ?? '',
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                );

                                                $prazoSubTarefa = dataBrasileira(
                                                    $sub['data_prazo'] ?? ''
                                                );

                                                $statusSubTarefa = $sub['status'];
                                                $classeSubTarefa = classeStatus($statusSubTarefa);
                                            ?>

                                        <li class="subtask <?= $classeSubTarefa ?>">

                                            <details>

                                                <summary>
                                                    <span class="task-name">
                                                        <?= $nomeSubTarefa ?>
                                                    </span>

                                                    <span class="task-due">
                                                        Prazo: <?= $prazoSubTarefa ?>
                                                    </span>

                                                    <span class="badge <?= $classeSubTarefa ?>">
                                                        <?= textoStatus($statusSubTarefa) ?>
                                                    </span>
                                                </summary>

                                                <?php if (!empty($descricaoSubTarefa)): ?>
                                                <p>
                                                    <?= nl2br($descricaoSubTarefa) ?>
                                                </p>
                                                <?php endif; ?>

                                            </details>

                                        </li>

                                        <?php endforeach; ?>

                                    </ul>

                                    <?php endif; ?>

                                </div>

                            </details>

                        </li>

                        <?php endforeach; ?>

                        <?php else: ?>

                        <li class="task-empty">
                            Nenhuma tarefa cadastrada neste projeto.
                        </li>

                        <?php endif; ?>

                    </ul>

                    <?php endif; ?>

                    <div class="project-actions">
                        <a class="btn btn-edit" href="editar_projeto.php?id=<?= $id ?>">
                            Editar projeto
                        </a>

                        <form method="POST"
                            onsubmit="return confirm('Tem certeza que deseja excluir este projeto? Essa ação não poderá ser desfeita.');">

                            <input type="hidden" name="excluir_projeto" value="<?= $id ?>">

                            <button type="submit" class="btn btn-delete">
                                Excluir projeto
                            </button>
                        </form>
                    </div>

            </article>
            <?php endwhile; ?>
            <?php else: ?>
            <div class="empty">
                <h2>Nenhum projeto encontrado</h2>
                <p>Cadastre um novo projeto ou tente outra busca.</p>
            </div>
            <?php endif; ?>
        </section>
    </main>
    <script>
    const pesquisa = document.getElementById('pesquisaProjetos');
    const projetos = document.querySelectorAll('.project');

    pesquisa.addEventListener('input', function() {
        const termo = this.value.toLowerCase();

        projetos.forEach(projeto => {
            const nome = projeto.querySelector('h2').textContent.toLowerCase();

            projeto.style.display = nome.includes(termo) ? '' : 'none';
        });
    });
    </script>
</body>

</html>