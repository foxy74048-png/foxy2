# Plano da fundadora — como tocar a Foxy com 8 a 10 horas por semana

Escrito em 27/11/2026, depois do diagnóstico da empresa. Complementa o `plano-comercial-90-dias.md`
(o que vender e para quem) com o **como**: decisões, agenda da semana e a lista do que fazer em ordem.

Situação de partida:

- 1 conta pagante (GAAF, R$ 30/mês). 14 contas no Studio.
- A Foxy ainda não sustenta ninguém: é sustentada pela renda pessoal da fundadora. **Isso é uma vantagem:** não
  há pressa de caixa, então dá para fazer certo e com calma, mas é preciso parar de gastar tempo no que não vende.
- Tempo disponível: 8 a 10 horas por semana.
- Commerce: nenhum lojista paga nem se comprometeu a pagar.

---

## 1. As 4 decisões (valem até 31/03/2027)

1. **Um motor só: o Foxy Studio.** É o único produto com contas, oferta e concorrência mapeada.
2. **Commerce, Finanças e Foxy AI ficam em manutenção.** Só correção de erro e segurança. Nada novo.
   O Commerce volta a crescer no dia em que **3 lojistas pagarem** (ou assinarem um compromisso de pagar).
   O Finanças continua de uso interno.
3. **Porta de entrada para funcionalidade nova no Studio:** só entra se uma cliente (pagante ou em teste)
   pediu, e o pedido está anotado na planilha com o nome dela. Sem nome, não entra.
4. **70% do tempo vende, 30% faz produto.** Com 10 horas, são 7 de venda e 3 de produto e administração.

> Se alguma dessas decisões mudar, anotar aqui a data e o motivo.

---

## 2. A semana de 10 horas

| Bloco | Quando (sugestão) | Duração | O que faz |
|---|---|---|---|
| Painel | Segunda | 1h | Admin → Métricas e "Pede atenção"; atualizar a planilha; escolher as 10 pessoas da semana |
| Venda 1 | Terça | 2h | 10 mensagens novas (modelos em `mensagens-de-contato.md`) + responder quem respondeu |
| Venda 2 | Quarta | 2h | Demonstrações de 15 min (até 4) e migração de dados de quem topou |
| Venda 3 | Quinta | 2h | Acompanhar contas em teste (dia 3 e dia 6), lembretes, pedir indicação |
| Produto | Sexta | 2h | Só o que está na planilha com nome de cliente; deploy |
| Empresa | Sábado | 1h | Financeiro da Foxy, contador, segurança, conteúdo da semana seguinte |

Com 8 horas, cortar o bloco de produto pela metade e manter os de venda. **Venda nunca é o bloco que se corta.**

**Metas ajustadas ao tempo** (o plano de 90 dias foi escrito sem limite de horas):

| | Mês 1 | Mês 2 | Mês 3 |
|---|---|---|---|
| Contatos novos por semana | 10 | 10 | 10 + 1 parceiro |
| Demonstrações no mês | 6 | 8 | 8 |
| Pagantes acumulados | 4 | 9 | 15 |
| MRR | R$ 120 | R$ 270 | R$ 450+ |

15 pagantes em 90 dias com 10 horas por semana é uma meta boa. Bater 20 é bônus.

---

## 3. Lista em ordem (marque ✔ e a data)

### Semana 1 — destravar (só você consegue fazer)

- [ ] Deploy do Studio com tudo que está no `main`.
- [ ] Stripe: cupom R$ 10 para sempre, plano Profissional, 20 resgates → código `FUNDADORA`;
      `FOXY_FOUNDER_CODE=FUNDADORA` no `.env` do foxy2 + `config:cache` (passo a passo no plano de 90 dias, seção 0).
- [ ] Gravar o vídeo de demonstração de 15 min (roteiro no plano de 90 dias, seção 0, item 4).
- [ ] Marcar horário com o contador (perguntas na seção 4 abaixo).
- [ ] Ligar a verificação em duas etapas em: AWS, Stripe, GitHub, Google/Gmail da Foxy, Anthropic, registro do domínio.
- [ ] Guardar todas as senhas num gerenciador de senhas (Bitwarden gratuito serve).

### Semana 2 — as 14 contas que já existem

- [ ] Mandar mensagem para cada uma das 14 contas (Admin → Contas). Pergunta única:
      "o que faltou para o Foxy Studio te ajudar no dia a dia?". Anotar cada resposta na planilha.
- [ ] Oferecer a Fundadora para quem usou e parou.
- [ ] Começar a lista de 100 nomes (`planilha-contatos.csv`), com 20 nomes.

### Semana 3 — o primeiro ciclo de venda

- [ ] 10 contatos novos, 2 a 4 demonstrações.
- [ ] Migrar os dados de quem topar **no mesmo dia** da demonstração.
- [ ] Lançar o custo do servidor (EC2) no financeiro da Foxy (Studio → Admin → Financeiro, centro "Geral",
      repete todo mês). Ver o valor na fatura da AWS.

### Semana 4 — segurança e números

- [ ] Teste de restauração: baixar o último backup do Studio e subir numa cópia local. Anotar a data aqui.
      Backup que nunca foi restaurado não é backup.
- [ ] Escrever o documento "se eu sumir por 2 semanas" (seção 5).
- [ ] Primeira reunião de conselho do mês (seção 6).

---

## 4. Contador — o que perguntar (levar impresso)

1. O meu MEI faturou R$ 83.208 em 2026 com o meu trabalho pessoal. Já passei do limite de R$ 81 mil (até 20% acima).
   O que muda em janeiro? Pago a diferença em guia separada? Viro ME a partir de quando?
2. Posso vender **software por assinatura (SaaS)** no mesmo CNPJ? Qual CNAE? (várias fontes dizem que SaaS não é
   permitido no MEI.)
3. Vale abrir **um CNPJ separado só para a Foxy** (ME no Simples), deixando o trabalho pessoal separado?
   Qual anexo do Simples e qual alíquota para software (Fator R, pró-labore)?
4. Preciso emitir **nota fiscal de serviço (NFS-e)** para cada assinatura? Pela prefeitura ou nacional?
5. A Stripe recebe em reais e repassa: como lançar as taxas? E o dinheiro que entra fora da Stripe (GAAF)?
6. Contas da Anthropic, AWS e domínio são pagas em dólar no cartão: como lançar como despesa da empresa?

Não decidir nada disso sozinha nem pela internet. A resposta do contador vira uma linha em `docs/DECISOES.md` do Studio.

---

## 5. Continuidade e LGPD (nicho de saúde = dado sensível)

Anamnese, ficha de estética e diário de terapia são **dados sensíveis de saúde** (LGPD, art. 11). O Studio já tem
exportação dos dados da cliente, termos e privacidade. Falta:

- [ ] Revisar os termos e a política de privacidade dizendo que **a profissional é a controladora** dos dados das
      clientes dela e a Foxy é a **operadora** (quem guarda por ordem dela). Isso protege a Foxy.
- [ ] Escrever, numa página, o **plano de incidente**: o que fazer se vazar ou se alguém entrar numa conta
      (trocar chaves, avisar as profissionais afetadas, avisar a ANPD quando houver risco relevante).
- [ ] Definir quem é a encarregada de dados (pode ser você) e o e-mail de contato na política de privacidade.
- [ ] Documento **"se eu sumir por 2 semanas"**, guardado fora do computador: onde estão as senhas, como acessar o
      servidor, como reiniciar o site, o contato do contador, quem avisa as clientes e o que dizer.

Se em algum momento for contratar advogado, a revisão dos termos é o primeiro pedido.

---

## 6. Reunião de conselho do mês (último sábado, 1h)

Responder por escrito, aqui embaixo, todo mês:

1. Pagantes e MRR no começo e no fim do mês. De onde veio cada novo pagante?
2. Quem saiu, e por quê?
3. Quanto a Foxy gastou no mês (Admin → Financeiro) e quanto entrou?
4. Quantas horas foram para venda e quantas para produto?
5. Quais funcionalidades entraram, e qual cliente pediu cada uma?
6. As 3 decisões do próximo mês.

### Registro

| Mês | Pagantes | MRR | Gasto | Horas venda/produto | Decisões |
|---|---|---|---|---|---|
| dez/2026 | | | | | |
