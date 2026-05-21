# Checklist de Aderência ao PDF da A3

Este arquivo resume onde cada exigência do PDF está atendida no projeto.

## 1. Definição do tema e problema real

- **Requisito do PDF:** propor um problema real que demande uma solução inteligente.
- **Como o projeto atende:** o trabalho aborda o problema de excesso de opções em catálogos digitais e a dificuldade de recomendar filmes relevantes de forma personalizada.
- **Onde está no projeto:** `docs/relatorio_a3.md`, seções `1. Introdução`, `1.1 Justificativa do tema` e `2.1 Problemática`.

## 2. Justificativa técnica da abordagem de IA

- **Requisito do PDF:** justificar a escolha entre abordagem simbólica e conexionista.
- **Como o projeto atende:** o relatório explica por que o grupo escolheu uma abordagem conexionista com `K-Means` e também registra por que uma abordagem puramente simbólica teria menor flexibilidade para o problema.
- **Onde está no projeto:** `docs/relatorio_a3.md`, seções `2.2 Escolha da abordagem de IA` e `3.2 Justificativa simbólica vs. conexionista`.

## 3. Modelagem da solução e aplicação do algoritmo em Python/Colab

- **Requisito do PDF:** apresentar o protótipo, aplicar o algoritmo em `Python/Colab` e mostrar métricas de desempenho.
- **Como o projeto atende:** a modelagem já existia em PHP e agora também conta com uma execução acadêmica em Python compatível com Google Colab.
- **Onde está no projeto:**
  - `scripts/analysis_colab.py`
  - `data/processed/analysis_python.json`
  - `results/metricas_python.json`
  - `results/resumo_modelo_python.json`

## 4. Métricas de desempenho

- **Requisito do PDF:** apresentar resultados com métricas.
- **Como o projeto atende:** o trabalho calcula `Precision@10`, `Recall@10`, `F1@10`, `Hit Rate@10` e `Coverage`.
- **Onde está no projeto:** `docs/relatorio_a3.md`, seção `3.5 Métricas de desempenho`, além dos arquivos de `results/`.

## 5. Conclusão e ética

- **Requisito do PDF:** concluir o trabalho destacando experiência e aspectos éticos.
- **Como o projeto atende:** o relatório finaliza com conclusão técnica e uma discussão ética sobre viés, bolha de conteúdo, privacidade e transparência.
- **Onde está no projeto:** `docs/relatorio_a3.md`, seção `4. Conclusão e ética`.

## 6. Referências e apresentação

- **Requisito do PDF:** entregar arquivo completo com referências e apresentar o pitch do projeto.
- **Como o projeto atende:** o relatório possui referências e o projeto mantém um roteiro de apresentação em separado.
- **Documento complementar:** a entrega também conta com um documento detalhado para o professor, reunindo identificação do grupo, justificativa técnica, modelagem, resultados e validação.
- **Onde está no projeto:**
  - `docs/relatorio_a3.md`
  - `docs/documentacao_entrega_professor.md`
  - `docs/roteiro_apresentacao.md`

## 7. Observação importante

- A camada visual do sistema continua em `PHP 8.3`, o que é útil para demonstração.
- A exigência específica de `Python/Colab` agora está coberta pelo script `scripts/analysis_colab.py`, pensado para execução local ou em notebook/Colab.
