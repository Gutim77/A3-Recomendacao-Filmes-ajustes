# Roteiro de Apresentação

## 1. Abertura

Boa noite / bom dia. Nosso trabalho da A3 apresenta um sistema de recomendação de filmes que aplica Inteligência Artificial para sugerir títulos com base no perfil de cada usuário. A modelagem acadêmica foi organizada em Python compatível com Google Colab, e a demonstração visual foi mantida em PHP.

## 2. Problema

Hoje os catálogos de filmes possuem milhares de opções. Isso dificulta a escolha do usuário. O problema que buscamos resolver foi: como recomendar filmes relevantes de forma automática e personalizada?

## 3. Base de dados

Utilizamos o dataset MovieLens Latest Small, com avaliações reais de usuários. Após a filtragem, trabalhamos com:

- 610 usuários;
- 1.297 filmes;
- 54.560 avaliações para treino;
- 13.338 avaliações para teste.

## 4. Modelo escolhido

Optamos por uma abordagem conexionista com K-Means. A justificativa é que preferências de filmes são subjetivas e difíceis de representar apenas com regras fixas. Então agrupamos usuários com gostos semelhantes e, depois, usamos a afinidade por gêneros para gerar as recomendações.

Também registramos a comparação com a alternativa simbólica. Regras fixas seriam mais limitadas para lidar com perfis híbridos de gosto, por isso a abordagem conexionista foi a escolha mais adequada para o problema.

## 5. Como o sistema funciona

O sistema:

1. lê as avaliações e os gêneros dos filmes;
2. monta um perfil por usuário;
3. agrupa usuários em clusters;
4. calcula um ranking dos filmes ainda não assistidos;
5. entrega um top 10 de recomendações.

Na parte acadêmica, esse fluxo pode ser executado pelo script `analysis_colab.py`, compatível com Python e Google Colab. Na apresentação, usamos o dashboard em PHP para mostrar os resultados de forma visual.

## 6. Resultados

Os principais resultados foram:

- melhor número de clusters: 4;
- silhouette: 0,1379;
- Precision@10: 0,0359;
- Recall@10: 0,0321;
- F1@10: 0,0339;
- Hit Rate@10: 0,2668.

Esses números mostram que o sistema conseguiu acertar recomendações relevantes para parte significativa dos usuários.

## 7. Demonstração

Na interface do projeto, podemos selecionar um usuário, visualizar o cluster ao qual ele pertence, ver os gêneros mais fortes do perfil, consultar as recomendações geradas e abrir a saída em JSON para mostrar a estrutura dos dados.

## 8. Ética

Também discutimos aspectos éticos como viés nos dados, privacidade e risco de criar bolhas de conteúdo, já que sistemas de recomendação podem influenciar diretamente o que o usuário consome.

## 9. Encerramento

Concluímos que a aplicação de IA em recomendação de filmes é viável, relevante e alinhada aos conteúdos estudados na disciplina, além de mostrar como o agrupamento pode apoiar decisões em sistemas reais.
