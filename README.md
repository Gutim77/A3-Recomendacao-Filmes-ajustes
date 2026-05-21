# A3 - Recomendação de Filmes com Python/Colab e PHP

Projeto da disciplina de Inteligência Artificial com foco em recomendação de filmes usando uma abordagem conexionista baseada em `K-Means` e recomendação híbrida por gênero. A parte acadêmica de modelagem e métricas agora pode ser executada em `Python`, inclusive de forma compatível com `Google Colab`, enquanto o dashboard de demonstração continua em `PHP 8.3`.

## O que esta versão entrega

- agrupamento de usuários por preferência de gêneros;
- recomendação personalizada com explicação textual por item;
- identificação automática do perfil do usuário no cadastro com IA baseada nos filmes escolhidos;
- refinamento da IA com avaliação guiada de 5 filmes após o cadastro;
- execução acadêmica do algoritmo em `Python/Colab` pelo arquivo `scripts/analysis_colab.py`;
- dashboard web com filtros por cluster, usuário e quantidade de recomendações;
- métricas de avaliação como `Precision@10`, `Recall@10`, `F1@10`, `Hit Rate@10` e `Coverage`;
- endpoint JSON em `public/api.php` para demonstrar integração;
- relatório, checklist de aderência ao PDF e roteiro de apresentação prontos para adaptação do grupo.

## Estrutura

- `data/raw`: dataset MovieLens.
- `data/processed`: análises consolidadas em JSON, incluindo a versão em Python.
- `docs`: relatório da A3, checklist dos requisitos e roteiro de apresentação.
- `public`: dashboard web e API em JSON.
- `results`: métricas, destaques e exemplos detalhados, incluindo saídas da execução em Python.
- `scripts`: automações auxiliares, geração de PDF e análise compatível com Colab.
- `src`: classes PHP do projeto.

## Como abrir no VS Code

1. Abra o arquivo `A3-Recomendacao-Filmes.code-workspace`.
2. Para gerar os resultados da parte acadêmica em Python, rode `python3 scripts/analysis_colab.py`.
3. Se quiser regenerar também a análise do dashboard em PHP, rode `php run_analysis.php`.
4. Para visualizar o dashboard, execute `php -S localhost:8000 -t public`.
5. Abra `http://localhost:8000` no navegador.
6. Crie um usuário em `cadastro.php`, escolha alguns filmes favoritos e conclua a etapa de avaliação de 5 filmes para ver a IA em ação.

## Arquivos-chave para os requisitos da A3

- Relatório principal: `docs/relatorio_a3.md`
- Documento detalhado para entrega: `docs/documentacao_entrega_professor.md`
- Checklist de conformidade com o PDF: `docs/checklist_requisitos_a3.md`
- Roteiro de apresentação: `docs/roteiro_apresentacao.md`
- Explicação pronta da IA no cadastro: `docs/explicacao_ia_cadastro.md`
- Execução acadêmica em Python/Colab: `scripts/analysis_colab.py`
- Resultados em Python: `results/metricas_python.json` e `results/resumo_modelo_python.json`

## Endpoints úteis

- Dashboard: `http://localhost:8000`
- API completa: `http://localhost:8000/api.php`
- API por usuário: `http://localhost:8000/api.php?user=1&limit=5`

## Requisitos

- Python 3.10 ou superior para a execução acadêmica em `scripts/analysis_colab.py`.
- PHP 8.3 ou superior para o dashboard web.
- Dataset `ml-latest-small` já incluído em `data/raw`.
