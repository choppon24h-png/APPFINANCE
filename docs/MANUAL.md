# Manual do SOMASE

Este é o manual oficial do SOMASE — Controle Financeiro. Ele é aberto dentro do
próprio sistema em **Manual**, no menu da barra lateral, abaixo de Suporte técnico.

> **Regra do projeto:** toda funcionalidade nova ou alterada precisa atualizar este
> arquivo na mesma entrega. O histórico de versões no fim do manual é conferido
> automaticamente pelos testes: se a versão do banco (migration) não aparecer aqui,
> `tests/FeaturesTest.php` falha.

## 1. Primeiros passos

Ao criar a conta o sistema mostra, no painel, o bloco **Primeiros passos** com três
etapas na ordem certa: cadastrar a conta, conferir as categorias e fazer o primeiro
lançamento. A ordem não é enfeite: **sem conta não existe lançamento**, porque todo
lançamento precisa dizer de onde o dinheiro saiu ou entrou.

1. **Cadastre sua primeira conta** em `/contas/nova`: banco, carteira, poupança,
   investimento ou cartão de crédito.
2. **Confira as categorias** em `/categorias`. As categorias padrão já vêm criadas;
   ajuste os nomes para o seu jeito de organizar.
3. **Faça o primeiro lançamento** em `/lancamentos/novo`. Escolha a conta, o valor, a
   data e salve.

O bloco desaparece sozinho quando você tem conta e lançamento. Se quiser esconder
antes, clique em **Já sei, esconder**; para ver de novo, o manual tem o atalho
**Rever primeiros passos** (ou abra o painel com o roteiro reaberto).

### Data de nascimento

No cadastro (e na tela de completar cadastro do Google/Microsoft), a data de
nascimento pode ser **digitada no teclado**: digite só os números e as barras entram
sozinhas (`05031990` vira `05/03/1990`). Também funciona colar `05/03/1990`,
`05-03-1990` ou `1990-03-05`. O sistema exige pelo menos 18 anos (configurável em
`REGISTRATION_MIN_AGE`).

## 2. Contas

Uma conta é onde o dinheiro fica. Tipos disponíveis: **corrente**, **poupança**,
**investimento**, **carteira (dinheiro)**, **outros** e **cartão de crédito**.

- **Saldo inicial e data**: o saldo que a conta tinha no dia escolhido. A partir dele o
  sistema soma entradas e saídas.
- **Modalidades**: uma conta principal pode agrupar corrente, poupança e cartões do
  mesmo banco pelo botão **+ Modalidade**. O total consolidado aparece na conta
  principal e cada modalidade mantém o próprio saldo.
- **Conta cartão de crédito**: em vez de saldo, mostra **limite total**, **limite
  disponível** e **fatura atual**. O cartão não entra no saldo total do painel —
  limite de crédito não é dinheiro em conta.
- **Desativar** uma conta esconde ela dos seletores sem apagar o histórico.

### Moeda, corretora e investimento no exterior

Contas do tipo **investimento** aceitam configuração internacional:

| Campo | Para que serve |
| --- | --- |
| **Moeda** | Real, dólar, euro ou cripto. O saldo é guardado na moeda escolhida e convertido para real pela cotação do momento. |
| **Corretora** | Lista com Nomad, Avenue, XP, Rico, Clear, Binance e outras; aceita nome livre. Corretora internacional marca o investimento como **exterior** automaticamente. |
| **Código do ativo** | BTC, ETH, PETR4, VOO… com sugestões do catálogo. Em cripto é obrigatório, porque a cotação é por ativo. |
| **Investimento no exterior** | Marca que o dinheiro está fora do Brasil (aparece como selo azul na lista). |
| **Acompanhar cotação em tempo real** | Renova a cotação a cada 15 minutos e recalcula o valor de hoje das aplicações naquela moeda. |

O catálogo de ativos é alimentado por APIs públicas, sem chave: a **brapi.dev**
traz ações, FIIs e ETFs da B3, a **CoinGecko** traz as criptos e uma semente local
cobre renda fixa (CDB, LCI, Tesouro, fundos). O botão **Atualizar catálogo**, no
formulário da conta, sincroniza tudo e a busca do campo de ativo consulta o banco
primeiro e a internet só quando o termo não está catalogado.

### Cotação de dólar, euro e cripto

A cotação vem da **AwesomeAPI** (dólar e euro em tempo real), com dois planos B:
**open.er-api.com** para moedas e **CoinGecko** para cripto. Se um provedor falhar, o
sistema tenta o próximo e mantém a última cotação gravada, sem travar a tela.

- A coleta acontece ao abrir **Contas** ou **Investimentos** e também pelo botão
  **Atualizar cotação**; cada coleta vale 15 minutos.
- O valor em real de uma conta ou aplicação em outra moeda aparece sempre como
  **valor de hoje**, com a cotação usada logo abaixo.
- Em `/investimentos` a coluna **Aplicado** mostra o valor original na moeda
  (US$ 1.000,00, por exemplo) e **Valor de hoje** mostra a conversão atualizada.

## 3. Lançamentos

`/lancamentos` lista tudo o que entra e sai. Por padrão abre nos **débitos do mês**;
qualquer filtro na tela muda isso (tipo, status, conta, categoria, centro de custo e
período). Acima da lista ficam os cartões do mês: despesas, receitas, pendentes e o
resultado.

### Como lançar

Em `/lancamentos/novo`:

1. escolha **receita** ou **despesa** (ou use **Transferir** para mover entre contas);
2. informe descrição, valor, data de lançamento e vencimento;
3. escolha a conta, a categoria, o centro de custo e a forma de pagamento;
4. salve. O status inicial é sempre **Pendente**.

Datas também podem ser digitadas no teclado no formato `dd/mm/aaaa`.

### Status

- **Pendente**: ainda não foi pago nem recebido.
- **Paga / Recebida**: baixado (o saldo da conta foi movimentado).
- **Vencida / Atrasada**: passou do vencimento sem baixa.
- **Cancelada**: fora dos cálculos.

A baixa é feita pelo botão de ✓ na lista ou pelo menu **•••**. Compra de cartão de
crédito não tem baixa direta: ela é quitada pela fatura.

| Status | Quando aparece | Efeito no saldo da conta |
|---|---|---|
| Pendente | ao salvar, ou ao importar sem baixa | nenhum até a baixa |
| Paga / Recebida | ao dar baixa | sai (despesa) ou entra (receita) |
| Vencida | venceu sem baixa | nenhum, mas entra no aviso do painel |
| Cancelada | ao cancelar | volta o saldo, se já tinha baixa |

### Selecionar e somar

Marque as caixas à esquerda das linhas: a barra inferior mostra **quantidade** e
**soma** dos selecionados (e o total por tipo). Desmarcar volta ao normal. Quando
todas as linhas marcadas são do mesmo cartão, a barra libera **Pagar fatura do
cartão**.

### Editar, duplicar e excluir

No menu **•••** de cada linha: **Editar**, **Duplicar** (repete o lançamento para
ajustar data e valor), **Excluir**. Exclusão pede confirmação e devolve o saldo.

## 4. Cartão de crédito e fatura

Compra no cartão nasce **Pendente** e não mexe em nenhum saldo bancário: ela só ocupa
o limite. A **fatura em aberto** é a soma das compras ainda não liquidadas — não é o
saldo da conta do cartão.

### Pagar a fatura

Abra `/cartoes/{id}/fatura` pelo botão **Pagar fatura** na lista de lançamentos, pelo
menu **•••** ou pela barra de seleção. Na tela:

1. escolha o que pagar: **a fatura toda**, **somente as compras marcadas** ou **outro
   valor (parcial)**;
2. informe **de qual conta sai o dinheiro** — e use **+ Adicionar outra conta** para
   dividir entre duas ou mais contas (ex.: metade no Nubank, metade no C6);
3. confira o rodapé: **Rateado** precisa fechar com o valor pago (**Falta R$ 0,00**);
4. informe a data e registre.

O pagamento abate sempre as **compras mais antigas primeiro**. A compra só vira
**Paga** quando a soma dos abatimentos fecha o valor dela; enquanto faltar, continua
Pendente mostrando o quanto já foi pago.

Cada conta de origem gera uma **transferência** (saída na conta, entrada no cartão)
com o mesmo identificador, e o saldo da conta cai na hora. Não é receita nem despesa
nova: é pagamento de dívida.

### Importando a fatura do cartão

Em `/lancamentos/importar`, escolha o **cartão** em Conta de destino. As compras entram
como **Pendentes**, com a forma de pagamento **Cartão de crédito** e o vencimento da
fatura. O vencimento considera o fechamento (7 dias antes do vencimento): compra feita
depois do fechamento cai na fatura do mês seguinte.

## 5. Importação em lote

`/lancamentos/importar` aceita **OFX** ou **CSV** (até 8 MB), por arquivo ou colando o
conteúdo. O fluxo é: ler o extrato → revisar a grade → importar selecionados.

- Linhas já importadas são reconhecidas e ignoradas (controle por identificador do
  lançamento no extrato).
- Linhas parecidas com algo já lançado aparecem com aviso de **similar**.
- O sistema **aprende**: categoria e centro de custo escolhidos para uma descrição
  ficam memorizados e voltam preenchidos na próxima importação, com o selo
  **Aprendido**.
- Extrato de conta bancária entra como pago/recebido; extrato de cartão entra como
  pendente.

## 6. Categorias, formas de pagamento e centros de custo

- **Categorias** (`/categorias`): agrupam receitas e despesas. Podem ser desativadas
  sem perder o histórico.
- **Formas de pagamento** (`/formas-pagamento`): PIX, boleto, débito em conta, cartão
  de crédito, dinheiro etc. Crie as suas quando precisar.
- **Imóveis e centros de custo** (`/centros-custo`): separam gastos por imóvel, obra,
  empresa ou projeto. O endereço pode ser preenchido pelo **CEP**, com busca em duas
  APIs (se uma falhar, a outra responde).

## 7. Investimentos

`/investimentos` reúne as aplicações: CDB, CDI, Tesouro, fundos e o que você cadastrar
em **Tipos de investimento**. Cada aplicação guarda valor investido, data, taxa
contratada e período.

- **Rendimento**: lance o rendimento do mês; o sistema soma ao valor investido.
- **Resgate**: informe o valor e a data; o dinheiro volta para a conta de origem.
- **Lançar estimado**: com a taxa contratada, o sistema calcula a receita estimada do
  período para você confirmar.
- **Aplicação em outra moeda**: se a conta é em dólar, euro ou cripto, digite o valor
  na moeda da conta. O sistema converte para real pela cotação do momento, guarda o
  valor original, a cotação usada, o código do ativo e a quantidade — e mostra o
  **valor de hoje** sempre atualizado.
- **Código do ativo e quantidade** são opcionais em renda fixa e obrigatórios para
  acompanhar cripto com precisão.

## 8. Relatórios

`/relatorios` monta o resumo por período com filtros de conta, categoria e centro de
custo, e permite exportar em **CSV** para abrir no Excel.

## 9. Transferências

`/transferencias/nova` move dinheiro entre contas do próprio usuário (ex.: conta
corrente → poupança). Gera dois lançamentos internos ligados pelo mesmo identificador
e **não** conta como receita nem despesa.

## 10. Suporte, manual e privacidade

- **Manual**: esta página, sempre atualizada junto com o sistema.
- **Suporte técnico**: abre o canal de atendimento (`/_suporte.php`).
- Seus dados ficam isolados por usuário; ninguém vê lançamentos de outra conta.

## 11. Perguntas frequentes

**Por que meu lançamento não mudou o saldo?** Porque está **Pendente**. Dê baixa
(botão ✓) ou pague pela fatura, no caso de cartão.

**Por que a fatura do cartão não é o saldo da conta do cartão?** Porque saldo de
cartão seria dívida. A fatura em aberto é o que falta pagar das compras.

**Posso pagar a fatura em duas contas?** Sim. Use **+ Adicionar outra conta** e feche o
rateio; cada conta é debitada pelo valor informado.

**A importação duplicou lançamentos?** Não deveria: o sistema guarda o identificador
do extrato. Se acontecer, confira se o arquivo é de outra conta.

**Esqueci a senha.** Use **Esqueci minha senha** na tela de login; o administrador
também pode redefinir em `/admin/usuarios`.

## 12. Histórico de versões

- **0012** — Conta de investimento com moeda (real, dólar, euro ou cripto), corretora,
  marcação de investimento no exterior e acompanhamento de cotação em tempo real;
  cotação de dólar, euro e cripto por API (AwesomeAPI, open.er-api e CoinGecko) com
  cache de 15 minutos; catálogo de ativos da B3 e cripto para cadastro; máscara de
  centavos em todos os campos de valor.
- **0011** — Manual do sistema dentro do app, aviso de primeiros passos no painel e
  data de nascimento digitável (máscara dd/mm/aaaa).
- **0010** — Fatura do cartão: compra pendente na importação, pagamento total, parcial
  e rateio entre contas.
- **0009** — Cartão de crédito como tipo de conta e memória de categoria/centro na
  importação.
- **0008** — Modalidades da mesma conta (corrente, poupança, cartão).
- **0007** — CEP com fallback, formas de pagamento, investimentos e centros de custo.
- **0006** — Leitura de documentos, anexos e imóveis.
- **0005** — Catálogo de bancos brasileiros (COMPE).
- **0004** — Cadastro, login social e painel administrativo.

## 13. Como manter este manual

Quem altera o sistema (pessoa ou agente) segue esta ordem:

1. implementar a funcionalidade e os testes;
2. **atualizar este arquivo**: a seção do módulo afetado, o texto da tela e o
   **Histórico de versões** com a nova migration;
3. rodar `php tests/FeaturesTest.php` — ele confere se a versão atual do schema
   aparece no histórico deste manual e se as seções obrigatórias existem;
4. só então commitar e publicar.

O arquivo vive em `docs/MANUAL.md` e é lido pelo `ManualController` em `/manual`.
Não edite o HTML da página: ele é gerado a partir deste markdown.
