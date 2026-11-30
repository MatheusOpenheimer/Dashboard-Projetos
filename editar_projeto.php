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

    $nome = trim($_POST["nome"] ?? "");
    $dataInicio = $_POST["data_inicio"] ?? "";
    $dataPrazo = $_POST["data_prazo"] ?? "";
    $critica = $_POST["critica"] ?? "";
    $tarefasPost = $_POST["tarefas"] ?? [];

    // Avisa exatamente o que está faltando, inclusive qual tarefa
    $erros = array_merge(
        validarProjeto($nome, $dataInicio, $dataPrazo),
        validarTarefas($tarefasPost)
    );

    if (!empty($erros)) {
        responderAjax(false, "Corrija os itens abaixo antes de salvar:", $erros);
    }

    mysqli_begin_transaction($conn);

    try {
        executar(
            $conn,
            "UPDATE projetos
             SET data_inicio = ?, data_prazo = ?, nome = ?, critica = ?
             WHERE id_projeto = ?",
            "ssssi",
            $dataInicio,
            $dataPrazo,
            $nome,
            $critica,
            $id
        );

        foreach ($tarefasPost as $tarefa) {
            salvarTarefa($conn, $id, $tarefa);
        }

        atualizarStatusProjeto($conn, $id);
        mysqli_commit($conn);

        responderAjax(true, "Projeto atualizado com sucesso!");
    } catch (Throwable $erro) {
        mysqli_rollback($conn);

        responderAjax(
            false,
            "Não foi possível salvar as alterações: " . $erro->getMessage()
        );
    }
}

/* ==========================================================
   BUSCAR DADOS PARA EXIBIR O FORMULÁRIO (requisição GET)
   ========================================================== */
$idProjeto = (int) ($_GET["id"] ?? 0);

$projeto = buscarTodos(executar(
    $conn,
    "SELECT * FROM projetos WHERE id_projeto = ?",
    "i",
    $idProjeto
))[0] ?? null;

if (!$projeto) {
    die("Projeto não encontrado.");
}

// Pessoas disponíveis para atribuição
$pessoas = buscarPessoas($conn);

// Tarefas do projeto, indexadas pelo id
$tarefas = [];

$linhasTarefas = buscarTodos(executar(
    $conn,
    "SELECT * FROM tarefas WHERE id_projeto = ? ORDER BY id_tarefa",
    "i",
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
         ORDER BY s.id_subtarefa",
        "i",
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
         WHERE t.id_projeto = ?",
        "i",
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
         WHERE t.id_projeto = ?",
        "i",
        $idProjeto
    ));

    foreach ($linhasResponsaveis as $linha) {
        $tarefas[$linha["id_tarefa"]]["responsaveis"][] = (int) $linha["cod_pessoa"];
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
        <button type="button" onclick="confirmarSaida(() => history.go(-1))" class="voltar">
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
                <input type="date" name="data_prazo" id="data_prazo" value="<?= h($projeto["data_prazo"]) ?>"
                    required>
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

                        <button type="button" class="remover-tarefa">Excluir tarefa</button>

                        <label class="campo campo-full">Nome da tarefa
                            <input type="text" name="tarefas[<?= $indice ?>][nome]"
                                value="<?= h($tarefa["nome"]) ?>" maxlength="200">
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
                <button type="button" onclick="confirmarSaida(() => history.go(-1))" class="btn-sec">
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

    <!-- Modal de confirmação ao sair -->
    <div class="modal-erro" id="modalConfirmarSaida" hidden>
        <div class="modal-conteudo" role="dialog" aria-modal="true">
            <h2>Tem certeza que deseja sair sem salvar?</h2>

            <div class="form-acoes">
                <button type="button" id="continuarEditando" class="btn">Continuar editando</button>
                <button type="button" id="sairSemSalvar" class="btn btn-delete">Sair sem salvar</button>
            </div>
        </div>
    </div>

    <script src="js/projeto_comum.js"></script>
    <script src="js/validacao_projeto.js"></script>
    <script>
        // ===== ELEMENTOS DA PÁGINA =====
        const inicio = document.getElementById('data_inicio');
        const prazo = document.getElementById('data_prazo');
        const listaTarefas = document.getElementById('lista-tarefas');
        const botaoAdicionarTarefa = document.getElementById('botaoAdicionarTarefa');
        const formularioEdicao = document.querySelector('.form-card');

        // O próximo índice começa depois das tarefas carregadas do banco.
        let proximoIndiceTarefa = <?= $indice ?>;

        // Pessoas disponíveis para atribuição
        const pessoas = <?= json_encode(
            $pessoas,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        ) ?>;

        // ===== FUNÇÕES AUXILIARES =====

        // Aplica os limites de data nas tarefas e subtarefas.
        function ajustaPrazos() {
            prazo.min = inicio.value;

            document.querySelectorAll('.prazo-tarefa').forEach(campo => {
                campo.min = inicio.value;
                campo.max = prazo.value || '';
            });

            // O prazo da subtarefa não pode passar do prazo da própria tarefa
            document.querySelectorAll('.prazo-subtarefa').forEach(campo => {
                const prazoTarefa = campo.closest('.tarefa-form').querySelector('.prazo-tarefa');

                campo.min = inicio.value;
                campo.max = prazoTarefa.value || prazo.value || '';
            });
        }

        // Renumera as tarefas e subtarefas visíveis.
        function atualizaTitulosTarefas() {
            listaTarefas.querySelectorAll('.tarefa-form:not([hidden])').forEach((tarefa, indice) => {
                tarefa.querySelector(':scope > legend').textContent = `Tarefa ${indice + 1}`;
            });

            listaTarefas.querySelectorAll('.lista-subtarefas').forEach(lista => {
                lista.querySelectorAll('.subtarefa-form:not([hidden])').forEach((subtarefa, indice) => {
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
                <button type="button" class="remover-tarefa">Remover tarefa</button>

                <label class="campo campo-full">Nome da tarefa
                    <input type="text" name="tarefas[${indice}][nome]" maxlength="200" placeholder="Ex.: Desenvolver a tela de login">
                </label>

                <label class="campo campo-full">Descrição
                    <textarea name="tarefas[${indice}][descricao]" rows="3" maxlength="1000" placeholder="Descreva o que precisa ser feito"></textarea>
                </label>

                <label class="campo campo-full">Caminho do arquivo
                    <input type="text" name="tarefas[${indice}][caminho_arquivo]" maxlength="500" placeholder="Ex.: \\\\SERVIDOR\\Projetos\\contrato.pdf">
                </label>

                <label class="campo">Prazo da tarefa
                    <input type="date" name="tarefas[${indice}][data_prazo]" class="prazo-tarefa">
                </label>

                <label class="campo">Status
                    <select name="tarefas[${indice}][status]">${OPCOES_STATUS}</select>
                </label>

                <fieldset class="campo campo-full responsaveis">
                    <legend>Responsáveis</legend>
                    <div class="chips">
                        ${gerarResponsaveis(`tarefas[${indice}][responsaveis][]`)}
                    </div>
                </fieldset>

                <section class="campo-full subtarefas-container">
                    <div class="subtarefas-cabecalho">
                        <strong>Subtarefas</strong>
                        <button type="button" class="btn-sec adicionar-subtarefa">+ Adicionar subtarefa</button>
                    </div>
                    <div class="lista-subtarefas" data-proximo-indice="0"></div>
                </section>
            `;

            ativarMinimizar(tarefa);
            listaTarefas.appendChild(tarefa);

            atualizaTitulosTarefas();
            ajustaPrazos();
            mostrarItemNovo(tarefa);
        });

        // ===== ADICIONAR SUBTAREFA =====
        function adicionarSubtarefa(tarefa) {
            const listaSubtarefas = tarefa.querySelector('.lista-subtarefas');
            const indiceTarefa = tarefa.dataset.indice;
            const indiceSubtarefa = Number(listaSubtarefas.dataset.proximoIndice || 0);
            listaSubtarefas.dataset.proximoIndice = indiceSubtarefa + 1;

            const prefixo = `tarefas[${indiceTarefa}][subtarefas][${indiceSubtarefa}]`;

            const subtarefa = document.createElement('fieldset');
            subtarefa.className = 'subtarefa-form';

            subtarefa.innerHTML = `
                <legend>Subtarefa</legend>
                <button type="button" class="remover-subtarefa">Remover subtarefa</button>

                <label class="campo campo-full">Nome da subtarefa
                    <input type="text" name="${prefixo}[nome]" maxlength="200" placeholder="Ex.: Criar estrutura do formulário">
                </label>

                <label class="campo campo-full">Descrição
                    <textarea name="${prefixo}[descricao]" rows="2" maxlength="1000" placeholder="Descreva o que precisa ser feito"></textarea>
                </label>

                <label class="campo campo-full">Caminho do arquivo
                    <input type="text" name="${prefixo}[caminho_arquivo]" maxlength="500" placeholder="Ex.: \\\\SERVIDOR\\Projetos\\contrato.pdf">
                </label>

                <label class="campo">Prazo da subtarefa
                    <input type="date" class="prazo-subtarefa" name="${prefixo}[data_prazo]">
                </label>

                <label class="campo">Status
                    <select name="${prefixo}[status]">${OPCOES_STATUS}</select>
                </label>

                <fieldset class="campo campo-full responsaveis">
                    <legend>Responsáveis</legend>
                    <div class="chips">
                        ${gerarResponsaveis(`${prefixo}[responsaveis][]`)}
                    </div>
                </fieldset>
            `;

            ativarMinimizar(subtarefa);
            listaSubtarefas.appendChild(subtarefa);

            atualizaTitulosTarefas();
            ajustaPrazos();
            mostrarItemNovo(subtarefa);
        }

        // ===== REMOVER TAREFA OU SUBTAREFA =====
        // Itens que já existem no banco são escondidos e marcados para exclusão.
        // Itens novos (ainda não salvos) simplesmente saem da tela.
        function removerItem(item) {
            const seletorId = item.classList.contains('tarefa-form')
                ? 'input[name$="[id_tarefa]"]'
                : 'input[name$="[id_subtarefa]"]';
            const campoId = item.querySelector(seletorId);

            if (!campoId) {
                item.remove();
                return;
            }

            const campoExcluir = document.createElement('input');
            campoExcluir.type = 'hidden';
            campoExcluir.name = campoId.name.replace(/\[id_(tarefa|subtarefa)\]$/, '[excluir]');
            campoExcluir.value = '1';

            item.appendChild(campoExcluir);
            item.hidden = true;
        }

        // ===== EVENTOS DA LISTA (adicionar/remover subtarefas e tarefas) =====
        listaTarefas.addEventListener('click', evento => {
            const botaoAdicionarSub = evento.target.closest('.adicionar-subtarefa');
            if (botaoAdicionarSub) {
                adicionarSubtarefa(botaoAdicionarSub.closest('.tarefa-form'));
                return;
            }

            const botaoRemoverSub = evento.target.closest('.remover-subtarefa');
            if (botaoRemoverSub) {
                removerItem(botaoRemoverSub.closest('.subtarefa-form'));
                atualizaTitulosTarefas();
                return;
            }

            const botaoRemoverTarefa = evento.target.closest('.remover-tarefa');
            if (botaoRemoverTarefa) {
                removerItem(botaoRemoverTarefa.closest('.tarefa-form'));
                atualizaTitulosTarefas();
            }
        });

        // Ao mudar o prazo de uma tarefa, atualiza o limite das subtarefas dela
        listaTarefas.addEventListener('change', evento => {
            if (evento.target.classList.contains('prazo-tarefa')) {
                ajustaPrazos();
            }
        });

        // ===== EVENTOS DE DATA =====
        inicio.addEventListener('change', ajustaPrazos);
        prazo.addEventListener('change', ajustaPrazos);

        // ===== ENVIO DO FORMULÁRIO =====
        // A validação e o aviso de pendências ficam em js/validacao_projeto.js
        formularioEdicao.addEventListener('submit', evento => {
            evento.preventDefault();

            enviarFormulario(formularioEdicao, () => {
                if (typeof liberarSaida === 'function') liberarSaida();
                window.location.href = 'projetos.php?salvo=1';
            });
        });

        // ===== INICIALIZAÇÃO =====
        iniciarTratamentoDeErros();
        atualizaTitulosTarefas();
        ajustaPrazos();

        listaTarefas.querySelectorAll('.tarefa-form').forEach(tarefa => {
            ativarMinimizar(tarefa);
            tarefa.querySelectorAll('.subtarefa-form').forEach(ativarMinimizar);
        });
    </script>
</body>

</html>