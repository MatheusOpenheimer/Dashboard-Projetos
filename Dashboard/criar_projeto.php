<?php
require "conexao.php";

$sql = "SELECT cod_pessoa, nome FROM pessoas ORDER BY nome";
$resultado = mysqli_query($conn, $sql);

$pessoas = [];

while ($pessoa = mysqli_fetch_assoc($resultado)) {
    $pessoas[] = $pessoa;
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
    <title>Criação de projeto | CUSTOM</title>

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

    <!-- ===== CONTEÚDO ===== -->
    <main class="form-page">
        <a href="projetos.php" class="voltar">&larr; Voltar para projetos</a>

        <div class="page-head">
            <div>
                <h1>Novo projeto</h1>
                <p>Preencha os dados do projeto e cadastre as tarefas iniciais. As subtarefas poderão ser adicionadas
                    depois.</p>
            </div>
        </div>

        <form class="form-card" action="<?= htmlspecialchars($_SERVER["PHP_SELF"], ENT_QUOTES, "UTF-8") ?>"
            method="post">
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
                    <option value="pendente" selected>Pendente</option>
                    <option value="andamento">Em andamento</option>
                    <option value="concluido">Concluído</option>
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
                    <fieldset class="tarefa-form" data-indice="0" data-proximo-subindice="0">
                        <legend>Tarefa 1</legend>
                        <button type="button" class="remover-tarefa" aria-label="Remover tarefa" hidden>Remover</button>

                        <label class="campo campo-full">Nome da tarefa
                            <input type="text" name="tarefas[0][nome]" maxlength="200"
                                placeholder="Ex.: Desenvolver a tela de login">
                        </label>

                        <label class="campo campo-full">Descrição (opcional)
                            <textarea name="tarefas[0][descricao]" rows="3" maxlength="1000"
                                placeholder="Descreva o que precisa ser feito"></textarea>
                        </label>
                        <label class="campo campo-full">Caminho do arquivo (opcional)
                            <input type="text" name="tarefas[0][caminho_arquivo]" maxlength="500"
                                placeholder="Cole o caminho completo do arquivo na rede">
                        </label>

                        <label class="campo">Prazo da tarefa
                            <input type="date" name="tarefas[0][data_prazo]" class="prazo-tarefa">
                        </label>

                        <label class="campo">Status
                            <select name="tarefas[0][status]">
                                <option value="pendente" selected>Pendente</option>
                                <option value="andamento">Em andamento</option>
                                <option value="concluido">Concluído</option>
                            </select>
                        </label>
                        <fieldset class="campo campo-full responsaveis">
                            <legend>Responsáveis</legend>
                            <div class="chips">
                                <?php foreach ($pessoas as $pessoa): ?>
                                <label class="chip">
                                    <input type="checkbox" name="tarefas[0][responsaveis][]"
                                        value="<?= (int) $pessoa["cod_pessoa"] ?>">
                                    <span><?= htmlspecialchars($pessoa["nome"], ENT_QUOTES, "UTF-8") ?></span>
                                </label>
                                <?php endforeach; ?>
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
                    </fieldset>
                </div>
                <p class="tarefas-nota">As tarefas são opcionais neste momento. O projeto pode ser criado sem tarefas.
                </p>
            </section>

            <div class="form-acoes campo-full">
                <a href="projetos.php" class="btn-sec">Cancelar</a>
                <button type="submit" class="btn">Salvar projeto</button>
            </div>
        </form>
    </main>

    <?php
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nome = mysqli_real_escape_string($conn, $_POST["nome"] ?? "");
    $data_inicio = $_POST["data_inicio"] ?? "";
    $data_prazo = $_POST["data_prazo"] ?? "";
    $status = $_POST["status"] ?? "";
    $critica = $_POST["critica"] ?? "";
    // Verifica se todas as tarefas e subtarefas possuem responsáveis.
    $erro_responsavel = "";

    if (!empty($_POST["tarefas"])) {
        foreach ($_POST["tarefas"] as $tarefa) {
            $nome_tarefa = trim($tarefa["nome"] ?? "");
            $prazo_tarefa = $tarefa["data_prazo"] ?? "";

            // Verifica somente tarefas que serão cadastradas.
            if ($nome_tarefa === "" || $prazo_tarefa === "") {
                continue;
            }

           // Verifica se existem subtarefas válidas.
            $possui_subtarefas = false;

            if (!empty($tarefa["subtarefas"])) {
                foreach ($tarefa["subtarefas"] as $subtarefa) {
                    $nome_subtarefa = trim($subtarefa["nome"] ?? "");
                    $prazo_subtarefa = $subtarefa["data_prazo"] ?? "";

                    if ($nome_subtarefa !== "" && $prazo_subtarefa !== "") {
                        $possui_subtarefas = true;
                        break;
                    }
                }
            }

            // Se não houver subtarefas, a tarefa precisa ter responsável.
            if (!$possui_subtarefas && empty($tarefa["responsaveis"])) {
                $erro_responsavel = "A tarefa '$nome_tarefa' precisa ter pelo menos um responsável.";
                break;
            }

            // Verifica as subtarefas.
            if (!empty($tarefa["subtarefas"])) {
                foreach ($tarefa["subtarefas"] as $subtarefa) {
                    $nome_subtarefa = trim($subtarefa["nome"] ?? "");
                    $prazo_subtarefa = $subtarefa["data_prazo"] ?? "";

                    if ($nome_subtarefa === "" || $prazo_subtarefa === "") {
                        continue;
                    }

                    if (empty($subtarefa["responsaveis"])) {
                        $erro_responsavel = "A subtarefa '$nome_subtarefa' precisa ter pelo menos um responsável.";
                        break 2;
                    }
                }
            }
        }
    }

    $salva = "INSERT INTO projetos
        (data_inicio, data_prazo, nome, status, critica)
        VALUES ('$data_inicio', '$data_prazo', '$nome', '$status', '$critica')";

    if ($erro_responsavel !== "") {
        echo "<script>alert(" . json_encode($erro_responsavel) . ");</script>";
    } else {
        if (mysqli_query($conn, $salva)) {
            $id_projeto = mysqli_insert_id($conn);

            $total_tarefas = 0;
            $total_subtarefas = 0;

            if (!empty($_POST["tarefas"])) {
                foreach ($_POST["tarefas"] as $tarefa) {
                    $nome_tarefa = trim($tarefa["nome"] ?? "");
                    $descricao = mysqli_real_escape_string($conn, $tarefa["descricao"] ?? "");
                    $caminho_arquivo = trim($tarefa["caminho_arquivo"] ?? "");
                    $caminho_arquivo = mysqli_real_escape_string($conn, $caminho_arquivo);
                    $prazo_tarefa = $tarefa["data_prazo"] ?? "";
                    $status_tarefa = $tarefa["status"] ?? "pendente";
                    $data_criacao = date("Y-m-d");

                    // Não cria tarefa sem nome ou prazo.
                    if ($nome_tarefa === "" || $prazo_tarefa === "") {
                        continue;
                    }

                    $nome_tarefa = mysqli_real_escape_string($conn, $nome_tarefa);

                    $salvar_tarefa = "INSERT INTO tarefas
                    (id_projeto, nome, descricao, data_prazo, status, data_criacao, caminho_arquivo)
                    VALUES
                    ('$id_projeto', '$nome_tarefa', '$descricao', '$prazo_tarefa', '$status_tarefa', '$data_criacao', '$caminho_arquivo')";

                    if (mysqli_query($conn, $salvar_tarefa)) {
                        $id_tarefa = mysqli_insert_id($conn);
                        $total_tarefas++;

                        // Salva os responsáveis da tarefa.
                        if (!empty($tarefa["responsaveis"])) {
                            foreach ($tarefa["responsaveis"] as $cod_pessoa) {
                                $cod_pessoa = (int) $cod_pessoa;

                                $salvar_responsavel = "INSERT INTO tarefas_responsaveis
                                    (id_tarefa, cod_pessoa)
                                    VALUES ('$id_tarefa', '$cod_pessoa')";

                                mysqli_query($conn, $salvar_responsavel);
                            }
                        }

                        // Salva as subtarefas vinculadas à tarefa.
                        if (!empty($tarefa["subtarefas"])) {
                            foreach ($tarefa["subtarefas"] as $subtarefa) {
                                $nome_subtarefa = trim($subtarefa["nome"] ?? "");
                                $descricao_sub = mysqli_real_escape_string(
                                    $conn,
                                    $subtarefa["descricao"] ?? ""
                                );

                                $prazo_sub = $subtarefa["data_prazo"] ?? "";
                                $status_sub = $subtarefa["status"] ?? "pendente";
                                $caminho_arquivo_sub = trim($subtarefa["caminho_arquivo"] ?? "");
                                $caminho_arquivo_sub = mysqli_real_escape_string($conn, $caminho_arquivo_sub);

                                // Não cria subtarefa sem nome ou prazo.
                                if ($nome_subtarefa === "" || $prazo_sub === "") {
                                    continue;
                                }

                                $nome_subtarefa = mysqli_real_escape_string(
                                    $conn,
                                    $nome_subtarefa
                                );

                                $salvar_subtarefa = "INSERT INTO subtarefas
                                (id_tarefa, nome, descricao, data_prazo, status, data_criacao, caminho_arquivo)
                                VALUES
                                ('$id_tarefa', '$nome_subtarefa', '$descricao_sub', '$prazo_sub', '$status_sub', '$data_criacao', '$caminho_arquivo_sub')";

                                if (mysqli_query($conn, $salvar_subtarefa)) {
                                    $id_subtarefa = mysqli_insert_id($conn);
                                    $total_subtarefas++;

                                    // Salva os responsáveis da subtarefa.
                                    if (!empty($subtarefa["responsaveis"])) {
                                        foreach ($subtarefa["responsaveis"] as $cod_pessoa) {
                                            $cod_pessoa = (int) $cod_pessoa;

                                            $salvar_responsavel_sub = "INSERT INTO subtarefas_responsaveis
                                                (id_subtarefa, cod_pessoa)
                                                VALUES ('$id_subtarefa', '$cod_pessoa')";

                                            mysqli_query($conn, $salvar_responsavel_sub);
                                        }
                                    }
                                }
                            }
                                                }

                        // ===== ATUALIZAR STATUS AUTOMÁTICO DA TAREFA =====
                        $sqlStatusTarefa = "
                            SELECT
                                COUNT(*) AS total,
                                SUM(CASE WHEN status = 'concluido' THEN 1 ELSE 0 END) AS concluidas,
                                SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) AS pendentes
                            FROM subtarefas
                            WHERE id_tarefa = '$id_tarefa'
                        ";

                        $resultadoStatusTarefa = mysqli_query($conn, $sqlStatusTarefa);
                        $dadosStatusTarefa = mysqli_fetch_assoc($resultadoStatusTarefa);

                        if ($dadosStatusTarefa["total"] > 0) {

                            if ($dadosStatusTarefa["concluidas"] == $dadosStatusTarefa["total"]) {
                                $novoStatusTarefa = "concluido";

                            } elseif ($dadosStatusTarefa["pendentes"] == $dadosStatusTarefa["total"]) {
                                $novoStatusTarefa = "pendente";

                            } else {
                                $novoStatusTarefa = "andamento";
                            }

                            $sqlAtualizarTarefa = "
                                UPDATE tarefas
                                SET status = '$novoStatusTarefa'
                                WHERE id_tarefa = '$id_tarefa'
                            ";

                            mysqli_query($conn, $sqlAtualizarTarefa);
                        }

                    } // fecha if (mysqli_query($conn, $salvar_tarefa))
                    
                }
            }

            echo '
                <dialog id="popupSalvo" class="popup">
                    <h2>Projeto salvo!</h2>
                    <p>Projeto criado com ' . $total_tarefas . ' tarefa(s) e ' . $total_subtarefas . ' subtarefa(s).</p>
                    <form method="dialog">
                        <button onclick="window.location.href=\'projetos.php\'" class="btn">OK</button>
                    </form>
                </dialog>
                <script>document.getElementById("popupSalvo").showModal();</script>
            ';
        } else {
            echo "Erro ao salvar o projeto: " . mysqli_error($conn);
        }
    }
}
?>


    <script>
    // ===== ELEMENTOS DA PÁGINA (declarados primeiro, antes de qualquer uso) =====
    const inicio = document.getElementById('data_inicio');
    const prazo = document.getElementById('data_prazo');
    const listaTarefas = document.getElementById('lista-tarefas');
    const botaoAdicionarTarefa = document.getElementById('botaoAdicionarTarefa');
    let proximoIndiceTarefa = 1; // o índice 0 já é usado pela primeira tarefa
    // ===== PESSOAS RESPONSÁVEIS =====
    const pessoas = <?= json_encode(
        $pessoas,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    // ===== DATAS =====
    // A data de início já vem com a data de hoje (formato AAAA-MM-DD)
    inicio.value = new Date().toLocaleDateString('en-CA');



    // O prazo do projeto não pode ser antes do início, e o prazo de cada
    // tarefa precisa ficar entre o início e o prazo do projeto.
    function ajustaPrazos() {
        prazo.min = inicio.value;

        document.querySelectorAll('.prazo-tarefa').forEach(campo => {
            campo.min = inicio.value;
            campo.max = prazo.value || '';
        });
    }

    inicio.addEventListener('change', ajustaPrazos);
    prazo.addEventListener('change', ajustaPrazos);
    ajustaPrazos();


    // ===== TAREFAS E SUBTAREFAS =====

    // Gera os responsáveis disponíveis para cada tarefa ou subtarefa.
    function gerarResponsaveis(nomeCampo) {
        return pessoas.map(pessoa => `
        <label class="chip">
            <input
                type="checkbox"
                name="${nomeCampo}"
                value="${Number(pessoa.cod_pessoa)}"
            >
            <span>${pessoa.nome.replace(/[&<>"']/g, caractere => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[caractere]))}</span>
        </label>
    `).join('');
    }


// Permite recolher e expandir tarefas e subtarefas.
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


    // Renumera as tarefas e controla o botão de remoção.
    function atualizaTitulosTarefas() {
        const tarefas = listaTarefas.querySelectorAll('.tarefa-form');

        tarefas.forEach((tarefa, indice) => {
            tarefa.querySelector(':scope > legend').textContent = `Tarefa ${indice + 1}`;
            tarefa.querySelector('.remover-tarefa').hidden = tarefas.length === 1;
        });
    }

    // Adiciona uma subtarefa dentro da tarefa selecionada.
    function adicionarSubtarefa(tarefa) {
        const indiceTarefa = tarefa.dataset.indice;
        const indiceSubtarefa = Number(tarefa.dataset.proximoSubindice);

        tarefa.dataset.proximoSubindice = indiceSubtarefa + 1;

        const lista = tarefa.querySelector('.lista-subtarefas');
        const subtarefa = document.createElement('fieldset');

        subtarefa.className = 'subtarefa-form';

        subtarefa.innerHTML = `
        <legend>Subtarefa</legend>

        <button type="button" class="remover-subtarefa">
            Remover
        </button>

        <label class="campo campo-full">Nome da subtarefa
            <input
                type="text"
                name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][nome]"
                maxlength="200"
                placeholder="Ex.: Criar formulário de login"
            >
        </label>

        <label class="campo campo-full">Descrição (opcional)
            <textarea
                name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][descricao]"
                rows="3"
                maxlength="1000"
                placeholder="Descreva o que precisa ser feito"
            ></textarea>
        </label>
        <label class="campo campo-full">Caminho do arquivo (opcional)
    <input
        type="text"
        name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][caminho_arquivo]"
        maxlength="500"
        placeholder="Cole o caminho completo do arquivo na rede"
        >
    </label>

        <label class="campo">Prazo da subtarefa
            <input
                type="date"
                name="tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][data_prazo]"
                class="prazo-subtarefa"
            >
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
                ${gerarResponsaveis(`tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}][responsaveis][]`)}
            </div>
        </fieldset>
    `;

        tornarMinimizavel(subtarefa);
        lista.appendChild(subtarefa);

        ajustaPrazos();

        subtarefa.querySelector('input[name$="[nome]"]').focus();
    }

    // Adicionar tarefa.
    botaoAdicionarTarefa.addEventListener('click', () => {
        const indice = proximoIndiceTarefa++;

        const tarefa = document.createElement('fieldset');
        tarefa.className = 'tarefa-form';
        tarefa.dataset.indice = indice;
        tarefa.dataset.proximoSubindice = 0;

        tarefa.innerHTML = `
        <legend>Tarefa</legend>

        <button type="button" class="remover-tarefa" aria-label="Remover tarefa">
            Remover
        </button>

        <label class="campo campo-full">Nome da tarefa
            <input
                type="text"
                name="tarefas[${indice}][nome]"
                maxlength="200"
                placeholder="Ex.: Desenvolver a tela de login"
            >
        </label>

        <label class="campo campo-full">Descrição (opcional)
            <textarea
                name="tarefas[${indice}][descricao]"
                rows="3"
                maxlength="1000"
                placeholder="Descreva o que precisa ser feito"
            ></textarea>
        </label>
        <label class="campo campo-full">Caminho do arquivo (opcional)
    <input
        type="text"
        name="tarefas[${indice}][caminho_arquivo]"
        maxlength="500"
        placeholder="Cole o caminho completo do arquivo na rede"
        >
        </label>

        <label class="campo">Prazo da tarefa
            <input type="date" name="tarefas[${indice}][data_prazo]" class="prazo-tarefa">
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

        tornarMinimizavel(tarefa);
        listaTarefas.appendChild(tarefa);

        atualizaTitulosTarefas();
        ajustaPrazos();

        tarefa.querySelector('input[name$="[nome]"]').focus();
    });

    // Adicionar ou remover subtarefas.
    listaTarefas.addEventListener('click', evento => {
        const botaoAdicionar = evento.target.closest('.adicionar-subtarefa');

        if (botaoAdicionar) {
            const tarefa = botaoAdicionar.closest('.tarefa-form');
            adicionarSubtarefa(tarefa);
            return;
        }

        const botaoRemover = evento.target.closest('.remover-subtarefa');

        if (botaoRemover) {
            botaoRemover.closest('.subtarefa-form').remove();
        }
    });

    // Remover tarefa.
    listaTarefas.addEventListener('click', evento => {
        const botao = evento.target.closest('.remover-tarefa');

        if (!botao) return;

        botao.closest('.tarefa-form').remove();
        atualizaTitulosTarefas();
    });

    // Aplica os limites de data nas tarefas e subtarefas.
    function ajustaPrazos() {
        prazo.min = inicio.value;

        document.querySelectorAll('.prazo-tarefa').forEach(campo => {
            campo.min = inicio.value;
            campo.max = prazo.value || '';
        });

        document.querySelectorAll('.prazo-subtarefa').forEach(campo => {
            const tarefa = campo.closest('.tarefa-form');
            const prazoTarefa = tarefa.querySelector('.prazo-tarefa');

            campo.min = inicio.value;
            campo.max = prazoTarefa.value || prazo.value || '';
        });
    }

    inicio.addEventListener('change', ajustaPrazos);
    prazo.addEventListener('change', ajustaPrazos);

    listaTarefas.addEventListener('change', evento => {
        if (evento.target.classList.contains('prazo-tarefa')) {
            ajustaPrazos();
        }
    });

    atualizaTitulosTarefas();
    ajustaPrazos();
    // Habilita recolhimento na tarefa inicial.
    listaTarefas.querySelectorAll('.tarefa-form').forEach(tarefa => {
        tornarMinimizavel(tarefa);
    });

    // ===== VALIDAÇÃO DOS RESPONSÁVEIS =====

document.querySelector('.form-card').addEventListener('submit', evento => {
    const tarefas = listaTarefas.querySelectorAll('.tarefa-form');

    for (const tarefa of tarefas) {
        const nomeTarefa = tarefa.querySelector('input[name$="[nome]"]').value.trim();
        const prazoTarefa = tarefa.querySelector('.prazo-tarefa').value;

        // Ignora tarefas que não foram preenchidas.
        if (nomeTarefa === "" || prazoTarefa === "") {
            continue;
        }

       
        // Busca as subtarefas existentes dentro da tarefa.
        const subtarefas = tarefa.querySelectorAll('.subtarefa-form');

        // Verifica se existe pelo menos uma subtarefa preenchida.
        const possuiSubtarefas = Array.from(subtarefas).some(subtarefa => {
            const nome = subtarefa.querySelector('input[name$="[nome]"]').value.trim();
            const prazo = subtarefa.querySelector('input[type="date"]').value;

            return nome !== "" && prazo !== "";
        });

        const responsaveisTarefa = tarefa.querySelectorAll(
            ':scope > .responsaveis input[name$="[responsaveis][]"]:checked'
        );

        if (!possuiSubtarefas && responsaveisTarefa.length === 0) {
            evento.preventDefault();
            alert(`Selecione pelo menos um responsável para a tarefa "${nomeTarefa}".`);
            return;
        }

        // Verifica os responsáveis de cada subtarefa.


        for (const subtarefa of subtarefas) {
            const nomeSubtarefa = subtarefa.querySelector('input[name$="[nome]"]').value.trim();
            const prazoSubtarefa = subtarefa.querySelector('input[type="date"]').value;

            if (nomeSubtarefa === "" || prazoSubtarefa === "") {
                continue;
            }

            const responsaveisSubtarefa = subtarefa.querySelectorAll(
                'input[name$="[responsaveis][]"]:checked'
            );

            if (responsaveisSubtarefa.length === 0) {
                evento.preventDefault();
                alert(`Selecione pelo menos um responsável para a subtarefa "${nomeSubtarefa}".`);
                return;
            }
        }
    }
});
    </script>
</body>

</html>