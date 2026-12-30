# LGPD e segurança

Escrito em 29/12/2026, na revisão feita antes de publicar o Commerce da Cidade. Vale para o app foxy2 (Commerce, Finanças, Foxy AI e Admin). O Foxy Studio tem código e documentos próprios. **Não substitui a revisão de um advogado.**

## 1. Quem responde pelos dados

| Dados | Responsável (controlador) | Papel da Foxy |
|---|---|---|
| Cliente, pedido e endereço de uma loja | A loja | Operadora: guarda e processa em nome dela |
| Conta do lojista e da equipe | Foxy | Controladora |
| Entregador e "Peça às lojas" | Foxy | Controladora; as lojas aprovadas recebem o contato |
| Finanças pessoais | Foxy | Controladora |

## 2. O que guardamos no Commerce e por quanto tempo

| Dado | Para quê | Base legal proposta | Prazo |
|---|---|---|---|
| Nome, WhatsApp, endereço, e-mail e CPF opcionais do comprador | Entregar e emitir nota | Contrato e obrigação legal | Enquanto a loja usar; some a pedido, menos venda e nota |
| Chave Pix para devolução (criptografada) | Devolver o dinheiro | Contrato | 30 dias depois de resolvida |
| Localização de "Perto de mim" (arredondada, só na sessão) | Mostrar lojas próximas | Permissão | Dura a visita |
| Pedido em "Peça às lojas" | Lojas responderem | Permissão | 7 dias + 30 |
| Entregador: nome, CPF/CNPJ, WhatsApp, veículos | Conferir e apresentar | Permissão | Até apagar; recusado, 90 dias |
| Lojista: nome, e-mail, senha embaralhada | Conta | Contrato | Enquanto houver conta |
| Cópia de segurança | Recuperar o sistema | Interesse legítimo | 14 dias no servidor; conferir a regra do S3 |

**Fornecedores:** AWS São Paulo (servidor e S3), Google (e-mail), Stripe (mensalidade), Anthropic (raposa) e Focus NFe (nota, quando a loja ligar). Google, Stripe e Anthropic podem processar fora do Brasil.

## 3. Pedido de uma pessoa sobre os próprios dados

1. Confirmar quem é, pelo mesmo WhatsApp ou e-mail do cadastro. Nunca pedir foto de documento sem necessidade.
2. **Comprador:** encaminhar para a loja. Ela corrige ou apaga em Clientes › a pessoa. Se a loja não responder, a Foxy ajuda.
3. **Entregador ou "Peça às lojas":** a própria pessoa apaga pelo link que recebeu.
4. **Finanças:** Perfil › apagar a conta.
5. Responder rápido (a lei fala em 15 dias para a declaração completa) e anotar data, pedido e resposta.

## 4. Se houver vazamento ou invasão

1. **Conter:** trocar as senhas e chaves atingidas, suspender o acesso e guardar os registros (não apagar nada).
2. **Entender:** quais dados, de quantas pessoas, desde quando.
3. **Avisar:** havendo risco relevante, comunicar a ANPD e as pessoas em até 3 dias úteis contados de quando se soube que atingiu dados pessoais (Resolução CD/ANPD 15/2024; empresa de pequeno porte teria o dobro, confirmar com advogado). Se o dado for de cliente de loja, avisar a loja na hora.
4. **Corrigir e anotar** o que aconteceu e o que mudou.

## 5. Proteções conferidas em 29/12/2026

- Só as portas 22, 80 e 443 abertas; banco e WhatsApp só por dentro do servidor. SSH só com chave, com bloqueio de tentativas.
- HTTPS obrigatório, cookies seguros, `.env` inacessível pela internet, modo de erro detalhado desligado.
- Cada loja só enxerga os próprios dados, com permissões por papel e teste automático.
- Limite de tentativas no login e nos formulários públicos; páginas do comprador por link assinado; avisos do Stripe e dos marketplaces com assinatura conferida.
- Cópia de segurança diária no servidor e no S3.
- `composer audit` sem falhas conhecidas. **Rodar todo mês** e atualizar.

## 6. O que ainda falta

- [x] Verificação em duas etapas para a equipe da Foxy (`docs/08`).
- [ ] Verificação em duas etapas para donos de loja.
- [ ] Reiniciar o servidor para valer a atualização do sistema (derruba o Studio por alguns minutos).
- [ ] Testar a restauração de uma cópia de segurança e conferir por quantos dias o S3 guarda.
- [ ] Trocar o Gmail pessoal por um e-mail do domínio para enviar mensagens.
- [ ] Advogado: termos do lojista, do entregador e do morador, os avisos de privacidade e as bases legais da seção 2.
