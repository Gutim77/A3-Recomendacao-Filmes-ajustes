# Explicação pronta da IA de cadastro

Neste projeto, a IA foi aplicada no momento do cadastro do usuário para personalizar as recomendações de filmes desde o primeiro acesso. Em vez de pedir que a pessoa escolha manualmente um perfil pronto, o sistema pede alguns filmes favoritos e usa essas escolhas para descobrir automaticamente os gêneros e o perfil predominante do usuário.

O modelo lê os gêneros associados aos filmes escolhidos e compara esse conjunto com os perfis extraídos da análise do dataset MovieLens. Esses perfis foram organizados com base em agrupamento `K-Means` e recomendação híbrida por gênero. A partir dessa comparação, a IA identifica qual perfil de gosto tem maior proximidade com o novo usuário e salva automaticamente esse resultado no sistema.

Depois disso, o projeto executa uma segunda etapa de refinamento: o usuário avalia 5 filmes sugeridos com base nos gêneros informados. Essas notas reforçam os sinais de preferência e permitem recalcular o perfil com mais precisão. Assim, a IA não depende apenas da escolha inicial de gêneros, mas também do comportamento do usuário ao avaliar exemplos concretos.

Na interface final, o sistema mostra:

- o perfil identificado pela IA;
- os 3 gêneros mais fortes detectados;
- uma explicação textual do motivo da classificação;
- recomendações personalizadas alinhadas ao perfil encontrado.

Em resumo, a contribuição de IA neste projeto está em identificar automaticamente o gosto cinematográfico de um usuário novo, reduzir o problema de "cold start" e melhorar a personalização das recomendações logo no início do uso.
