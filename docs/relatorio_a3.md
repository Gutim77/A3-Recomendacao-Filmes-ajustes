# A3 - Inteligência Artificial

## Recomendação de Filmes com Python/Colab e dashboard em PHP

**Curso:** Ciência da Computação  
**UC:** Inteligência Artificial  
**Tema:** Sistema de recomendação de filmes  
**Integrantes:** Pablo Henrique de Castro Silva (RA: 192312531), Alison Cesar Rodrigues Junior (RA: 192411414) e Augusto Duarte de Sousa (RA: 192310995)  
**Professor(es):** Edmilson Silva e Nilton Assis

## 1. Introdução

O presente trabalho propõe o desenvolvimento de uma solução inteligente para recomendação de filmes, com o objetivo de sugerir títulos compatíveis com o perfil de preferência de cada usuário. A proposta foi escolhida por se tratar de um problema real, amplamente presente em plataformas digitais, onde a grande quantidade de opções torna difícil a escolha manual de conteúdos relevantes.

O objetivo geral é aplicar técnicas de Inteligência Artificial para identificar padrões de gosto entre usuários e, a partir disso, recomendar filmes ainda não assistidos. Como objetivos específicos, o projeto busca:

- analisar um conjunto real de avaliações de filmes;
- construir perfis de preferência com base em gêneros cinematográficos;
- agrupar usuários com comportamentos semelhantes;
- gerar recomendações personalizadas;
- avaliar o desempenho da solução com métricas objetivas.

Para aderir ao requisito acadêmico da A3, a modelagem e a execução analítica do algoritmo foram disponibilizadas em **Python compatível com Google Colab**, enquanto a camada de demonstração visual foi mantida em **PHP 8.3**. Dessa forma, o trabalho atende ao requisito técnico do PDF sem abrir mão do protótipo web desenvolvido pelo grupo.

## 1.1 Justificativa do tema

O tema "recomendação de filmes" foi escolhido porque combina utilidade prática, disponibilidade de dados reais e aderência aos conteúdos estudados em Inteligência Artificial. Sistemas de recomendação são exemplos clássicos de aplicações de IA, pois utilizam padrões históricos para apoiar decisões futuras de forma automatizada.

## 2. Aplicando a IA

### 2.1 Problemática

Em plataformas de streaming e catálogos digitais, o usuário geralmente encontra milhares de opções de filmes. Sem um mecanismo inteligente, a busca por títulos adequados se torna demorada e pouco eficiente. Assim, a problemática central do projeto é:

**como recomendar filmes relevantes para um usuário com base em seu histórico de avaliações?**

Para resolver esse problema, utilizou-se o dataset **MovieLens Latest Small**, composto por avaliações de usuários reais sobre filmes de diferentes gêneros. A partir dessas informações, foi possível extrair padrões de preferência e transformá-los em recomendações.

### 2.2 Escolha da abordagem de IA

A abordagem escolhida foi **conexionista/data-driven**, utilizando o algoritmo **K-Means** como núcleo de agrupamento. A justificativa técnica para essa escolha é a seguinte:

- o comportamento de preferência por filmes é subjetivo e varia muito entre usuários;
- seria difícil representar esse comportamento apenas com regras fixas e totalmente simbólicas;
- o agrupamento permite descobrir padrões emergentes diretamente dos dados;
- a recomendação pode ser refinada usando a similaridade entre o perfil do usuário e os gêneros dos filmes.

Uma abordagem puramente simbólica, baseada somente em regras do tipo "se gosta de ação então recomendar filme X", teria menor flexibilidade para capturar nuances entre usuários. Já a abordagem conexionista permite que os grupos sejam formados a partir dos próprios dados, tornando a solução mais adaptável.

## 3. Desenvolvimento

### 3.1 Base de dados

Foi utilizado o conjunto **MovieLens Latest Small**, contendo:

- **610 usuários** após filtragem;
- **1.297 filmes** considerados na etapa final;
- **54.560 avaliações de treino**;
- **13.338 avaliações de teste**.

Para melhorar a consistência dos resultados, foram aplicados filtros mínimos:

- usuários com pelo menos **20 avaliações**;
- filmes com pelo menos **20 avaliações**.

### 3.2 Justificativa simbólica vs. conexionista

O enunciado da A3 exige que o grupo justifique tecnicamente a escolha entre uma abordagem simbólica e uma abordagem conexionista. Neste projeto, essa decisão foi tratada de forma explícita.

Uma abordagem **simbólica** poderia ser implementada com regras fixas, por exemplo: "se o usuário gosta de ação e ficção científica, então recomendar filmes do mesmo conjunto". Esse caminho tem a vantagem de ser facilmente interpretável, mas apresenta limitações importantes:

- exige que o grupo defina manualmente regras para muitos perfis possíveis;
- tem baixa flexibilidade diante de gostos híbridos ou ambíguos;
- não aproveita com eficiência padrões emergentes do dataset.

Já a abordagem **conexionista/data-driven**, usando `K-Means`, permite descobrir automaticamente grupos de usuários com comportamentos semelhantes a partir dos dados observados. Isso é mais compatível com um problema em que preferências são subjetivas, variáveis e influenciadas por múltiplos gêneros ao mesmo tempo.

Por esse motivo, o grupo escolheu a abordagem conexionista como núcleo do modelo. Ainda assim, o trabalho registra a comparação com a alternativa simbólica para atender de forma objetiva ao requisito do PDF.

### 3.3 Modelagem da solução

O funcionamento da solução ocorre em cinco etapas:

1. leitura dos arquivos `movies.csv` e `ratings.csv`;
2. criação de perfis de usuário a partir da média das notas por gênero;
3. padronização dos perfis;
4. agrupamento dos usuários com o algoritmo **K-Means**;
5. geração do ranking de recomendação combinando:
   - afinidade do usuário com os gêneros do filme;
   - força do filme dentro do cluster do usuário.

O valor de `k` foi testado entre 3 e 6 clusters. O melhor resultado foi obtido com:

- **k = 4**
- **silhouette final = 0,1379** na execução consolidada do projeto

Além disso, a combinação de pesos adotada na recomendação final foi:

- **0,7** para afinidade por conteúdo/gênero;
- **0,3** para força do filme dentro do cluster do usuário.

### 3.4 Execução acadêmica em Python/Colab

Além da implementação em PHP, o projeto passou a contar com uma execução acadêmica em Python por meio do arquivo `scripts/analysis_colab.py`. Esse script foi preparado para funcionar localmente ou em ambiente compatível com Google Colab, atendendo diretamente ao requisito descrito no PDF da A3.

Essa etapa em Python realiza:

- leitura dos arquivos `movies.csv` e `ratings.csv`;
- filtragem de usuários e filmes com baixa frequência;
- separação entre treino e teste;
- construção dos perfis por gênero;
- clusterização com `K-Means`;
- geração das recomendações;
- cálculo das métricas finais.

Os artefatos produzidos nessa execução ficam registrados em:

- `data/processed/analysis_python.json`;
- `results/metricas_python.json`;
- `results/resumo_modelo_python.json`;
- `results/recomendacoes_usuario_exemplo_python.json`.

Na execução Python registrada nesta versão do projeto, os resultados ficaram próximos da análise consolidada do protótipo, com pequenas variações esperadas pela inicialização controlada do `K-Means` e pela etapa de particionamento entre treino e teste. Isso mantém a aderência metodológica ao requisito do PDF sem comprometer a consistência acadêmica do trabalho.

### 3.5 Estrutura implementada no protótipo

O projeto foi organizado em módulos para separar a camada analítica da camada visual:

- `src/MovieLensRepository.php`: leitura e tratamento dos arquivos CSV;
- `src/KMeans.php`: implementação do algoritmo K-Means e do silhouette score;
- `src/MovieRecommender.php`: criação dos perfis, agrupamento, recomendação, explicação e avaliação;
- `run_analysis.php`: processamento geral do projeto;
- `scripts/analysis_colab.py`: execução acadêmica em Python/Colab;
- `public/index.php`: dashboard de demonstração para visualizar recomendações;
- `public/api.php`: saída estruturada em JSON para consulta técnica.

Essa estrutura facilita a manutenção do código e permite demonstrar tanto a parte analítica exigida pela A3 quanto a parte visual do protótipo.

### 3.6 Funcionalidades adicionadas

Para tornar o projeto mais completo e adequado à apresentação, foram adicionadas funções extras além do recomendador básico:

- painel com seleção de usuário, cluster e quantidade de recomendações;
- explicação textual para cada filme recomendado;
- exibição dos gêneros mais fortes do usuário;
- visualização dos clusters encontrados pelo K-Means;
- listagem de filmes mais avaliados e melhor avaliados;
- API em JSON para exportar os resultados do modelo.

### 3.7 Métricas de desempenho

As recomendações foram avaliadas com as métricas `Precision@10`, `Recall@10`, `F1@10`, `Hit Rate@10` e `Coverage`.

| Métrica | Resultado |
|---|---:|
| Precision@10 | 0,0359 |
| Recall@10 | 0,0321 |
| F1@10 | 0,0339 |
| Hit Rate@10 | 0,2668 |
| Coverage | 0,1727 |
| Usuários avaliados | 596 |

### 3.8 Interpretação dos resultados

Os resultados mostram que o sistema consegue recuperar itens relevantes para uma parcela considerável dos usuários, especialmente quando analisado pelo `Hit Rate@10`, que atingiu **26,68%**. Em outras palavras, aproximadamente um em cada quatro usuários avaliados recebeu pelo menos uma recomendação correta entre as dez primeiras posições.

O `Precision@10` e o `Recall@10` ficaram moderados, o que é esperado em sistemas de recomendação com base em agrupamento e sem uso de redes neurais profundas ou fatoração matricial avançada. Ainda assim, os números são suficientes para demonstrar a viabilidade do protótipo acadêmico e a capacidade do modelo de encontrar padrões úteis nos dados.

O `F1@10` reforça esse equilíbrio entre precisão e cobertura dos itens relevantes, mostrando que o sistema não apenas encontra alguns acertos, mas mantém consistência mínima entre os dois critérios.

Além disso, a métrica de `Coverage` indica que o sistema não se limita sempre aos mesmos poucos filmes, conseguindo recomendar aproximadamente **17,27%** do universo de filmes considerados.

### 3.9 Exemplo de recomendação

Para o **usuário 1**, pertencente ao **cluster 3**, o sistema produziu recomendações como:

- *Shrek (2001)*
- *Mulan (1998)*
- *Who Framed Roger Rabbit? (1988)*
- *Inside Out (2015)*
- *Aladdin (1992)*

Esse exemplo mostra que o modelo identificou afinidade com animação, aventura, fantasia e elementos de comédia/romance, coerentes com o perfil calculado.

### 3.10 Diferenciais da versão final

Como versão final do projeto, a solução apresenta diferenciais que aumentam sua qualidade acadêmica e visual:

- aderência explícita ao requisito de execução em `Python/Colab`;
- dashboard com aparência profissional para demonstração ao professor;
- navegação por usuário e cluster;
- explicação de por que cada filme foi recomendado;
- exportação em JSON, útil para testes e integração;
- organização em camadas, facilitando manutenção e leitura do código.

## 4. Conclusão e ética

O projeto demonstrou que é possível aplicar Inteligência Artificial para resolver o problema de recomendação de filmes por meio de uma abordagem conexionista baseada em agrupamento de usuários. O uso do **K-Means** permitiu encontrar perfis semelhantes, enquanto a combinação com similaridade por gênero tornou as recomendações mais personalizadas.

Do ponto de vista acadêmico, o trabalho permitiu integrar conceitos de:

- aprendizagem de máquina;
- modelagem de dados;
- avaliação de desempenho;
- tomada de decisão apoiada por IA.

### 4.1 Aspectos éticos

Mesmo sendo útil, um sistema de recomendação envolve questões éticas importantes:

- **viés nos dados:** se o histórico de avaliações estiver concentrado em certos perfis de usuários, as recomendações podem ficar desequilibradas;
- **efeito bolha:** o sistema pode recomendar sempre conteúdos parecidos, limitando a diversidade cultural;
- **privacidade:** o uso de histórico de comportamento exige cuidado com armazenamento e exposição de dados;
- **transparência:** o usuário deve ter clareza de que as recomendações são baseadas em padrões históricos e não em escolhas neutras.

Como melhoria futura, o sistema pode incluir mecanismos de diversidade, explicabilidade das recomendações e comparação com outros algoritmos, como filtragem colaborativa clássica, árvores de decisão fuzzy ou redes neurais.

## Referências

- GROUPLENS RESEARCH. *MovieLens Latest Datasets*. University of Minnesota.
- ROUSSEEUW, Peter J. *Silhouettes: a Graphical Aid to the Interpretation and Validation of Cluster Analysis*. 1987.
- TAN, Pang-Ning; STEINBACH, Michael; KUMAR, Vipin. *Introduction to Data Mining*.
