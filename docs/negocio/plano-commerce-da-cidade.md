# Plano de lançamento: Commerce da Cidade

Escrito em 29/12/2026. Primeira cidade: Poços de Caldas - MG. Tudo aqui é proposta: valores e metas mudam quando a dona decidir.

## 1. Planos

**Lojista** (sem comissão por venda em nenhum plano)

| Plano | Mensalidade | Para quem | Pessoas | Produtos | Marketplaces |
|---|---|---|---|---|---|
| **Loja da Cidade** (novo) | R$ 39,90 | Vende só na cidade | 2 | 250 | não inclui |
| Inicial | R$ 79 | Começando em marketplace | 2 | 300 | 1 |
| Profissional | R$ 149 | Vende em vários canais | 5 | 2.000 | 3 |
| Completo | R$ 249 | Loja maior | 15 | sem limite | todos |

- **Pacote de produtos:** +150 produtos por R$ 9,99 por mês, quantos precisar, em qualquer plano com limite. A loja aumenta e diminui sozinha em Assinatura, sem trocar de plano. Ex.: Loja da Cidade com 2 pacotes = 550 produtos por R$ 59,88.
- Os valores da Loja da Cidade e do pacote foram confirmados pela dona em 29/12/2026; os outros são provisórios. Nenhum plano pode ser assinado enquanto o preço não existir no Stripe.
- **Lojas do piloto (as 10 primeiras):** 60 dias grátis, em troca de conversar uma vez por semana e autorizar o uso do nome. Pelo Foxy Admin: Prorrogar teste.
- **Morador:** grátis.
- **Motoboy, agência, carro, van, caminhão e frete:** grátis. A Foxy aprova o cadastro e mostra o contato. O valor do frete é combinado direto, e a Foxy não recebe nem repassa esse dinheiro.

## 2. Etapas

Uma etapa só começa quando a anterior estiver completa.

| Etapa | O que fazer | Pronto quando |
|---|---|---|
| 1. Publicar | Backup, publicar, conferir o site no celular | Uma compra de teste foi do carrinho até a devolução |
| 2. Dez conversas | Mostrar a demonstração a 10 lojistas | 3 aceitaram o piloto |
| 3. Piloto fechado | Cadastrar 5 lojas de segmentos diferentes e 3 entregadores | Cada loja com pelo menos 15 produtos com foto |
| 4. Abrir ao morador | Cartaz com QR Code nas lojas, link no WhatsApp dos clientes delas | 20 pedidos pagos em 30 dias |
| 5. Cobrar | Criar os preços no Stripe, avisar o fim do teste com 15 dias | 3 lojas pagando |
| 6. Crescer | Abrir o cadastro, 20 lojas, depois a segunda cidade | Decisão com os números na mão |

**Quando parar e repensar:** se em 10 conversas ninguém aceitar o piloto grátis, ou se em 30 dias abertos houver menos de 5 pedidos pagos.

**Atenção ao plano da fundadora:** ele deixa o Commerce em manutenção até 31/03/2027 ou até 3 lojistas pagarem. As etapas 1 a 4 cabem em 2 a 3 horas por semana de conversa, sem funcionalidade nova. Se a prioridade mudar, anotar lá.

## 3. O que acompanhar toda semana

Lojas aprovadas · produtos com foto · pedidos pagos · pedidos por loja · procuras sem resposta · devoluções · lojas pagando.

## 4. Pendências da dona

**Para publicar**
- [x] Autorizar a publicação.
- [x] Escolher o WhatsApp que recebe quem quer participar.

**Antes de abrir ao morador**
- [ ] Advogado: revisar os termos do lojista, do entregador, do morador e a privacidade.
- [ ] Listar 10 lojistas e 5 entregadores conhecidos e marcar as conversas.

**Antes de cobrar**
- [x] Confirmar os valores da Loja da Cidade e do pacote.
- [ ] Criar no Stripe dois preços mensais, Loja da Cidade (R$ 39,90) e Pacote de 150 produtos (R$ 9,99), e passar os códigos `price_...`. Deixar a troca de plano desligada no portal do Stripe.
- [ ] Contador: a mensalidade de sistema cabe no MEI da Foxy?

**Nota fiscal (depois)**
- [ ] Contador: regras de nota do MEI em 2027, se a devolução desconta no mês em que aconteceu, e nota ao consumidor (NFC-e) em Minas.
- [ ] Uma loja do piloto com certificado digital, para testar a emissão.
