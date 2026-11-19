# Dashboard de Gerenciamento de Projetos

Sistema web desenvolvido para facilitar o gerenciamento, acompanhamento e organização de projetos, tarefas e subtarefas, permitindo visualizar o andamento das atividades e acompanhar as responsabilidades de cada integrante da equipe.

## Funcionalidades

### Gerenciamento de projetos
- Cadastro e acompanhamento de projetos.
- Definição de datas de início e prazo.
- Controle de status dos projetos.
- Classificação por criticidade.
- Visualização dos projetos cadastrados.

### Gerenciamento de tarefas
- Cadastro de tarefas vinculadas aos projetos.
- Definição de descrição, prazo e status.
- Associação de responsáveis.
- Expansão das tarefas para visualizar detalhes e subtarefas.

### Gerenciamento de subtarefas
- Cadastro de subtarefas vinculadas às tarefas.
- Definição de descrição, prazo e status.
- Associação de responsáveis.
- Visualização detalhada das atividades.

### Dashboard e indicadores
- Visualização de indicadores das atividades.
- Acompanhamento de atividades pendentes, em andamento e concluídas.
- Gráficos para acompanhamento das atividades por responsável.
- Identificação de atividades atrasadas.

### Filtros e pesquisa
- Pesquisa de projetos e atividades por texto.
- Filtro por status.
- Filtro por responsável.
- Filtro por ano.
- Atualização da visualização conforme os filtros selecionados.

### Arquivos e documentos
- Armazenamento do caminho dos arquivos relacionados às atividades.
- Acesso aos documentos em pastas compartilhadas da rede.
- Cópia do caminho do arquivo para facilitar o acesso.

## 🛠️ Tecnologias utilizadas

- **PHP** – Desenvolvimento do backend e processamento das informações.
- **MySQL** – Banco de dados relacional.
- **HTML5** – Estrutura das páginas.
- **CSS3** – Estilização e responsividade.
- **JavaScript** – Interatividade, filtros e funcionalidades dinâmicas.
- **Bootstrap** – Componentes e recursos visuais.
- **Chart.js** – Construção de gráficos e indicadores.
- **XAMPP** – Ambiente de desenvolvimento local.

## 🗄️ Estrutura do banco de dados

O banco de dados utiliza tabelas relacionadas para organizar as informações:

| Tabela | Descrição |
|---|---|
| `projetos` | Armazena os projetos cadastrados. |
| `tarefas` | Armazena as tarefas vinculadas aos projetos. |
| `subtarefas` | Armazena as subtarefas vinculadas às tarefas. |
| `pessoas` | Armazena os integrantes e seus dados. |
| `tarefas_responsaveis` | Relaciona tarefas aos responsáveis. |
| `subtarefas_responsaveis` | Relaciona subtarefas aos responsáveis. |
