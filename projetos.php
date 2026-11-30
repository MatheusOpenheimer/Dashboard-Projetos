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

                        $sql_tarefas = "SELECT nome, data_prazo, status
                                        FROM tarefas
                                        WHERE id_projeto = ?";
                        $stmt_tarefas = mysqli_prepare($conn, $sql_tarefas);
                        mysqli_stmt_bind_param($stmt_tarefas, "i", $id);
                        mysqli_stmt_execute($stmt_tarefas);
                        $tarefas = mysqli_stmt_get_result($stmt_tarefas);

                        $lista_tarefas = [];
                        $total_tarefas = 0;
                        $tarefas_concluidas = 0;

                        while ($tarefa = mysqli_fetch_assoc($tarefas)) {
                            $lista_tarefas[] = $tarefa;
                            $total_tarefas++;
                            if (($tarefa['status'] ?? '') === 'concluido') {
                                $tarefas_concluidas++;
                            }
                        }

                        $percentual = $total_tarefas > 0
                            ? (int) round(($tarefas_concluidas / $total_tarefas) * 100)
                            : 0;
                    ?>

            <article class="project">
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
                    <div class="progress">
                        <div class="progress-top">
                            <span>Progresso</span>
                            <strong><?= $percentual ?>%</strong>
                        </div>
                        <div class="bar" role="progressbar" aria-label="Progresso do projeto" aria-valuemin="0"
                            aria-valuemax="100" aria-valuenow="<?= $percentual ?>">
                            <i style="width: <?= $percentual ?>%"></i>
                        </div>
                        <p class="progress-detail">
                            <?= $tarefas_concluidas ?> de <?= $total_tarefas ?> tarefas concluídas
                        </p>
                    </div>

                    <ul class="tasks">
                        <?php if ($total_tarefas > 0): ?>
                        <?php foreach ($lista_tarefas as $tarefa): ?>
                        <?php
                                            $nome_tarefa = htmlspecialchars($tarefa['nome'] ?? '', ENT_QUOTES, 'UTF-8');
                                            $prazo_tarefa = dataBrasileira($tarefa['data_prazo'] ?? '');
                                            $status_tarefa = $tarefa['status'] ?? '';
                                            $classe = $status_tarefa === 'concluido' ? 'done' : (
                                                $status_tarefa === 'andamento' ? 'progress' : 'pending'
                                            );
                                            $status_texto = [
                                                'pendente' => 'Pendente',
                                                'andamento' => 'Em andamento',
                                                'concluido' => 'Concluída'
                                            ][$status_tarefa] ?? 'Não definido';
                                        ?>
                        <li class="task <?= $classe ?>">
                            <div class="task-info">
                                <span class="task-name"><?= $nome_tarefa ?></span>
                                <span class="task-due">Prazo:
                                    <?= htmlspecialchars($prazo_tarefa, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <span class="badge <?= $classe ?>"><?= $status_texto ?></span>
                        </li>
                        <?php endforeach; ?>
                        <?php else: ?>
                        <li class="task-empty">Nenhuma tarefa cadastrada neste projeto.</li>
                        <?php endif; ?>
                    </ul>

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