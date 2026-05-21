# Documentação de Entrega ao Professor

## 1. Identificação do trabalho

**Instituição:** Ânima Educação  
**Curso:** Ciência da Computação  
**Unidade:** UNA Bom Despacho  
**UC:** Inteligência Artificial  
**Tema do projeto:** Sistema de recomendação de filmes com Inteligência Artificial  
**Professores:** Edmilson Silva e Nilton Assis  

**Integrantes do grupo:**

- Pablo Henrique de Castro Silva — RA: 192312531
- Alison Cesar Rodrigues Junior — RA: 192411414
- Augusto Duarte de Sousa — RA: 192310995

## 2. Resumo executivo

Este trabalho apresenta o desenvolvimento de um sistema inteligente de recomendação de filmes baseado em análise de preferências de usuários. O objetivo principal foi construir uma solução de Inteligência Artificial capaz de sugerir filmes relevantes com base no histórico de avaliações de cada usuário.

O projeto foi estruturado para atender aos requisitos acadêmicos da A3 e, ao mesmo tempo, demonstrar a solução de forma prática. Por isso, o trabalho foi dividido em duas camadas complementares:

- uma camada **acadêmica e analítica**, implementada em **Python compatível com Google Colab**, responsável pela modelagem, clusterização, recomendação e cálculo das métricas;
- uma camada **visual e demonstrativa**, implementada em **PHP 8.3**, responsável pelo dashboard web e pela apresentação do protótipo ao professor.

Essa organização permitiu atender ao requisito de aplicação do algoritmo em Python/Colab sem perder o valor demonstrativo do site criado pelo grupo.

## 3. Problema real abordado

Plataformas de streaming e catálogos digitais oferecem milhares de opções de filmes ao usuário. Em cenários com grande volume de conteúdo, a escolha manual tende a ser demorada, pouco eficiente e sujeita à frustração. Assim, o problema real abordado neste trabalho foi:

**como recomendar filmes relevantes e personalizados com base no histórico de preferências dos usuários?**

O projeto busca resolver essa problemática por meio da identificação de padrões de gosto e da geração automatizada de recomendações coerentes com o perfil de cada usuário.

## 4. Objetivo geral e objetivos específicos

### 4.1 Objetivo geral

Desenvolver um sistema de recomendação de filmes que utilize técnicas de Inteligência Artificial para sugerir títulos compatíveis com o perfil de preferência do usuário.

### 4.2 Objetivos específicos

- analisar um dataset real com avaliações de filmes;
- construir perfis de usuários com base em gêneros cinematográficos;
- agrupar usuários com comportamentos semelhantes;
- gerar recomendações personalizadas;
- medir o desempenho da solução por meio de métricas objetivas;
- disponibilizar uma interface visual para demonstrar o funcionamento do sistema.

## 5. Base de dados utilizada

O dataset escolhido foi o **MovieLens Latest Small**, amplamente utilizado em pesquisas e protótipos de sistemas de recomendação. Esse conjunto contém avaliações reais de filmes feitas por usuários, além de informações sobre títulos e gêneros.

Após a filtragem aplicada pelo projeto, a base utilizada ficou com:

- **610 usuários**
- **1.297 filmes considerados**
- **54.560 avaliações de treino**
- **13.338 avaliações de teste**

Também foram adotados critérios mínimos para melhorar a consistência dos resultados:

- usuários com pelo menos **20 avaliações**
- filmes com pelo menos **20 avaliações**

Esses filtros ajudam a reduzir ruído e tornam os perfis de preferência mais representativos.

## 6. Justificativa técnica da abordagem escolhida

O enunciado da A3 exige a justificativa da escolha entre uma abordagem **simbólica** e uma abordagem **conexionista**. Neste projeto, o grupo optou por uma abordagem **conexionista/data-driven**, utilizando o algoritmo **K-Means** como núcleo do processo de agrupamento.

### 6.1 Possibilidade de abordagem simbólica

Uma abordagem simbólica poderia ser construída com regras fixas, como por exemplo:

- se o usuário gosta de ação, recomendar filmes de ação;
- se gosta de romance e comédia, recomendar comédias românticas;
- se avaliou bem ficção científica, priorizar esse gênero.

Essa estratégia tem a vantagem de ser simples e interpretável, mas apresenta limitações importantes:

- depende da criação manual de muitas regras;
- possui menor flexibilidade para representar gostos híbridos;
- não capta padrões emergentes de comportamento entre diferentes usuários;
- escala mal quando a quantidade de combinações de preferências aumenta.

### 6.2 Justificativa da abordagem conexionista

A abordagem conexionista foi escolhida porque o problema de recomendação de filmes envolve preferências subjetivas, variáveis e muitas vezes sobrepostas. Um mesmo usuário pode gostar simultaneamente de animação, aventura, romance e fantasia, por exemplo. Nesse tipo de cenário, uma modelagem baseada somente em regras fixas tende a ser rígida demais.

Com `K-Means`, foi possível:

- descobrir grupos de usuários com gostos semelhantes diretamente a partir dos dados;
- representar padrões de preferência sem precisar definir manualmente cada regra;
- combinar agrupamento com afinidade por gênero para gerar recomendações mais coerentes;
- tratar o problema de forma aderente aos conteúdos estudados em Inteligência Artificial.

Por esses motivos, a abordagem conexionista foi considerada mais adequada ao problema do que uma abordagem simbólica pura.

## 7. Modelagem da solução

O funcionamento do sistema foi estruturado nas seguintes etapas:

1. leitura dos arquivos `movies.csv` e `ratings.csv`;
2. filtragem de usuários e filmes com poucas interações;
3. separação dos dados em treino e teste;
4. criação de perfis de usuário a partir da média das notas por gênero;
5. padronização dos perfis;
6. agrupamento dos usuários por meio do algoritmo `K-Means`;
7. cálculo de uma pontuação híbrida para recomendar filmes ainda não assistidos;
8. avaliação dos resultados com métricas de desempenho.

### 7.1 Representação do perfil do usuário

Cada usuário foi representado por um vetor contendo sua afinidade média com os gêneros do catálogo. Em vez de trabalhar apenas com notas isoladas, o sistema consolida as avaliações em um perfil de preferência, permitindo comparar usuários e filmes de forma mais estruturada.

### 7.2 Escolha do número de clusters

O valor de `k` foi testado entre **3 e 6 clusters**, com seleção baseada em `silhouette score`.

Na análise consolidada do protótipo, o melhor resultado foi:

- **melhor k = 4**
- **silhouette final = 0,1379**

Na execução acadêmica em Python/Colab, os resultados ficaram próximos, com:

- **melhor k = 6**
- **silhouette final = 0,1235**

Essa pequena diferença é aceitável em processos de clusterização com inicialização controlada e confirma que a metodologia continua consistente em ambas as versões.

### 7.3 Estratégia de recomendação

A recomendação final não depende apenas do cluster. O projeto utiliza uma estratégia híbrida composta por:

- **0,7** de peso para afinidade de conteúdo/gênero;
- **0,3** de peso para força do filme dentro do cluster do usuário.

Com isso, o sistema não apenas encontra usuários semelhantes, mas também prioriza filmes compatíveis com os gêneros mais fortes de cada perfil.

## 8. Implementação do projeto

### 8.1 Execução acadêmica em Python/Colab

Para atender ao requisito do PDF, o projeto conta com o arquivo `scripts/analysis_colab.py`, responsável pela execução analítica principal.

Esse script realiza:

- leitura do dataset;
- filtragem dos dados;
- divisão treino/teste;
- construção dos perfis;
- clusterização com `K-Means`;
- geração das recomendações;
- cálculo das métricas finais;
- exportação dos resultados em JSON.

Arquivos gerados pela execução Python:

- `data/processed/analysis_python.json`
- `results/metricas_python.json`
- `results/resumo_modelo_python.json`
- `results/recomendacoes_usuario_exemplo_python.json`

### 8.2 Protótipo visual em PHP

Além da análise acadêmica, o grupo desenvolveu um protótipo visual em `PHP 8.3`, com foco em demonstração.

Esse protótipo inclui:

- dashboard com seleção de usuário e cluster;
- visualização das recomendações;
- exibição dos gêneros mais fortes do perfil;
- explicação textual para cada recomendação;
- página de detalhe do filme;
- API em JSON para consulta técnica.

Essa camada visual ajuda a apresentar o funcionamento da IA de forma clara e prática.

## 9. Estrutura de arquivos relevantes

Os principais arquivos do projeto são:

- `docs/relatorio_a3.md` — relatório acadêmico principal
- `docs/documentacao_entrega_professor.md` — documento detalhado de entrega
- `docs/roteiro_apresentacao.md` — roteiro de fala para a apresentação
- `docs/checklist_requisitos_a3.md` — checklist de aderência ao PDF
- `scripts/analysis_colab.py` — execução acadêmica em Python/Colab
- `run_analysis.php` — geração da análise da versão PHP
- `public/index.php` — dashboard visual
- `public/api.php` — endpoint em JSON
- `results/metricas.json` — métricas da análise consolidada do protótipo
- `results/metricas_python.json` — métricas da execução em Python

## 10. Resultados obtidos

### 10.1 Resultados da análise consolidada do protótipo

| Métrica | Resultado |
|---|---:|
| Precision@10 | 0,0359 |
| Recall@10 | 0,0321 |
| F1@10 | 0,0339 |
| Hit Rate@10 | 0,2668 |
| Coverage | 0,1727 |
| Usuários avaliados | 596 |

### 10.2 Resultados da execução em Python/Colab

| Métrica | Resultado |
|---|---:|
| Precision@10 | 0,0343 |
| Recall@10 | 0,0291 |
| F1@10 | 0,0315 |
| Hit Rate@10 | 0,2643 |
| Coverage | 0,1735 |
| Usuários avaliados | 594 |

### 10.3 Interpretação dos resultados

Os resultados mostram que o sistema possui capacidade real de sugerir itens relevantes para parte dos usuários avaliados. O `Hit Rate@10`, acima de 26% nas duas execuções, indica que aproximadamente um em cada quatro usuários recebeu ao menos uma recomendação correta entre as dez primeiras posições.

As métricas de `Precision@10` e `Recall@10` são moderadas, o que é compatível com um protótipo acadêmico baseado em clusterização e recomendação híbrida simples. Ainda assim, os resultados são suficientes para demonstrar:

- viabilidade da solução;
- aplicação real de técnicas de IA;
- uso de métricas objetivas de avaliação;
- coerência entre a proposta do trabalho e os resultados observados.

O valor de `Coverage` mostra ainda que o sistema não recomenda sempre os mesmos poucos filmes, o que amplia a variedade das sugestões.

## 11. Exemplo de recomendação

Na análise do projeto, o **usuário 1** recebeu recomendações como:

- *Shrek (2001)*
- *Mulan (1998)*
- *Who Framed Roger Rabbit? (1988)*
- *Inside Out (2015)*
- *Aladdin (1992)*

Esse exemplo demonstra que o modelo conseguiu identificar afinidade com animação, aventura, fantasia e comédia, produzindo um conjunto coerente de sugestões.

## 12. Aspectos éticos

O projeto também considerou aspectos éticos ligados ao uso de sistemas de recomendação, especialmente:

- **viés nos dados:** se o dataset refletir preferências desequilibradas, o sistema pode reproduzir esse viés;
- **efeito bolha:** recomendações muito parecidas podem limitar a diversidade cultural do usuário;
- **privacidade:** o histórico de comportamento deve ser tratado com cuidado;
- **transparência:** o usuário precisa compreender que a recomendação é baseada em padrões históricos, e não em neutralidade absoluta.

Esses pontos são relevantes porque sistemas de recomendação influenciam diretamente o consumo de informação e entretenimento.

## 13. Diferenciais do trabalho

Os principais diferenciais desta entrega são:

- atendimento explícito ao requisito de execução em **Python/Colab**;
- presença de um **protótipo visual funcional** em PHP;
- organização do projeto em camadas de análise e demonstração;
- uso de **métricas formais** de avaliação;
- presença de explicações textuais nas recomendações;
- documentação preparada para entrega e apresentação.

## 14. Como validar o projeto

Para validar a parte acadêmica em Python:

1. abrir o projeto no terminal;
2. executar `python3 scripts/analysis_colab.py`;
3. conferir os arquivos gerados em `results/` e `data/processed/`.

Para validar o protótipo visual:

1. executar `php run_analysis.php` caso deseje regenerar a análise do dashboard;
2. iniciar o servidor com `php -S localhost:8000 -t public`;
3. abrir `http://localhost:8000` no navegador.

## 15. Conclusão final

O trabalho desenvolvido atingiu o objetivo de aplicar Inteligência Artificial a um problema real de recomendação de filmes. A escolha da abordagem conexionista com `K-Means` foi tecnicamente justificada, a execução do algoritmo em Python/Colab foi disponibilizada para aderência ao enunciado, e o protótipo visual em PHP complementa a entrega de forma prática e demonstrativa.

Assim, o projeto reúne:

- problema real;
- justificativa técnica;
- modelagem de IA;
- protótipo funcional;
- métricas de desempenho;
- conclusão e reflexão ética.

## 16. Referências

- GROUPLENS RESEARCH. *MovieLens Latest Datasets*. University of Minnesota. Disponível em: <https://grouplens.org/datasets/movielens/>.
- ROUSSEEUW, Peter J. *Silhouettes: a Graphical Aid to the Interpretation and Validation of Cluster Analysis*. Journal of Computational and Applied Mathematics, 1987.
- TAN, Pang-Ning; STEINBACH, Michael; KUMAR, Vipin. *Introduction to Data Mining*. Boston: Pearson.
- RUSSELL, Stuart; NORVIG, Peter. *Artificial Intelligence: A Modern Approach*. 4. ed. Pearson.
