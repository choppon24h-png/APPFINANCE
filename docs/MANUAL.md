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

### Hierarquia nos seletores (conta principal e modalidades)

Em todo lugar que pede uma conta — filtro de **Lançamentos**, formulário de lançamento,
transferências, importação, relatórios e investimentos — a lista sai na ordem da
hierarquia, e não mais em ordem alfabética solta:

```
C6 CHOPP
  ↳ C6 CARTAO · Cartão de crédito
  ↳ C6 INVESTIMENTO · Investimento
ITAU CHOPP
  ↳ ITAU POUPANCA · Poupança
```

- A **conta principal** aparece primeiro, em ordem alfabética; as modalidades vêm
  logo abaixo dela, com o marcador **↳** e o **tipo** da conta no fim do nome.
- Se duas modalidades da mesma conta tiverem o **mesmo nome e o mesmo tipo**, o rótulo
  recebe o número da conta — `↳ C6 INVESTIMENTO · Investimento (conta #163)` — para
  você identificar qual é qual. Isso só acontece em cadastros antigos: o formulário
  agora **bloqueia** a criação de modalidade repetida e sugere editar a existente.
- Uma modalidade sempre herda o banco da conta principal, então não é preciso
  digitar a instituição de novo.

Para corrigir uma modalidade que ficou solta (cadastrada antes desta organização),
abra **Contas → Editar** na modalidade e escolha a conta principal no campo
**Faz parte de outra conta?**.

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

### Barra de cotações no topo

No canto direito do cabeçalho ficam três cápsulas com a cotação do dia:

```
▲ Dólar R$ 5,56 +1,06%    • Euro R$ 6,08 0,00%    ▼ Tether R$ 5,55 -0,18%
```

- **▲ verde** = subiu em relação à abertura do dia; **▼ vermelho** = caiu;
  **• cinza** = estável.
- Cada cápsula traz a seta, o nome da moeda, o valor em reais e o percentual do dia.
  Passar o mouse mostra o nome completo, a variação e a hora da coleta.
- Acima de 1500px aparece também o horário "atualizado HH:MM" no fim da barra — sempre
  no seu fuso horário (o sistema converte o horário do banco para o fuso da aplicação).
- A barra **se atualiza sozinha a cada 5 minutos**, sem recarregar a página (e também
  quando você volta para a aba). Quando o valor muda, a cápsula pisca uma vez.
- A variação é sempre medida contra a **primeira cotação do dia** daquela moeda, então
  a seta não muda de direção a cada atualização. Se ainda não houve coleta no dia, a
  primeira passa a ser a abertura (0,00%).
- Abaixo de 1300px a barra ganha uma linha própria abaixo do título (o título e o seu
  nome não ficam espremidos); no celular ela fica compacta e, abaixo de 480px, mostra
  só a seta, o nome e o valor.
- A cotação em si continua vindo da AwesomeAPI (com open.er-api e CoinGecko de
  reserva). Sem internet, a barra mantém o último valor gravado e apenas para de
  piscar.
## 3. Lançamentos

`/lancamentos` lista tudo o que entra e sai. Por padrão abre nos **débitos do mês**; o
seletor de **período** e os demais filtros (tipo, status, conta, categoria, centro de
custo) mudam o que aparece. Acima da lista ficam os cartões do mês: despesas, receitas,
pendentes e o resultado.

### Filtro de período

O filtro de datas é um **seletor de período**, sem precisar digitar "de" e "até" toda vez.
Ao abrir a tela ele já vem em **Este mês** com o tipo em **Despesas**, então você vê
direto as contas do mês. As opções são:

| Opção | O que mostra |
|---|---|
| **Este mês** (padrão) | do dia 1º ao último dia do mês corrente |
| **Hoje** | só os lançamentos do dia |
| **Esta semana** | de segunda a domingo da semana corrente |
| **Últimos 3 meses** | o mês atual e os dois anteriores |
| **Personalizado** | revela os campos **De** e **Até** para escolher qualquer intervalo |
| **Todos os períodos** | sem recorte de data (útil para ver atrasados antigos) |

Escolher uma opção pronta (mês, dia, semana, 3 meses ou todos) já recarrega a lista; em
**Personalizado** os campos **De/Até** aparecem preenchidos com o mês corrente — ajuste as
duas datas e clique em **Filtrar**. O período escolhido aparece em um **chip** ao lado dos
botões (por exemplo, "Débitos de dezembro de 2026" ou "De 01/11/2026 a 30/11/2026"), e a
**paginação** mantém o período ao avançar ou voltar de página. **Limpar filtros** devolve a
tela ao padrão (débitos do mês) e **🏠 Somente imóveis** volta ao mês filtrando só os
centros de custo do tipo imóvel.

No mês o chip acompanha o tipo escolhido: **Despesas** mostra "Débitos de dezembro de
2026", **Receitas** mostra "Créditos de dezembro de 2026" e **Todos os tipos** mostra "Mês
de dezembro de 2026".

### Faixa de eventos

Logo abaixo dos cartões do mês fica a faixa **Eventos**, com uma "pill" para cada evento
em andamento (nome, gasto e orçamento) e a opção **Todos os lançamentos**. Clicar em uma
pill filtra a lista por aquele evento — útil durante uma viagem ou obra, quando você lança
as contas sem parar. A faixa também traz **+ Novo evento** e o atalho **Gerenciar
eventos**. O evento escolhido aparece no seletor de evento dos filtros e em um chip que
sai em **Limpar filtros**; cada linha mostra a etiqueta do evento. Os detalhes do módulo
estão na seção **4. Eventos**.

### Como lançar

Em `/lancamentos/novo`:

1. escolha **receita** ou **despesa** (ou use **Transferir** para mover entre contas);
2. informe descrição, valor, data de lançamento e vencimento;
3. escolha a conta, a categoria, o centro de custo e a forma de pagamento;
4. confira o **Status**: ele já vem como **Pendente** (despesa) ou **Prevista** (receita);
5. salve. Se o lançamento já foi pago ou recebido, troque o status no próprio formulário
   — não é preciso salvar primeiro para dar baixa depois.

Datas também podem ser digitadas no teclado no formato `dd/mm/aaaa`.

### Status

O campo **Status** do formulário é um seletor: vem em aberto por padrão, para você não
precisar corrigir um lançamento que nasceu como pago, mas permite marcar a baixa na hora.
Escolher **Paga**/**Recebida** já movimenta o saldo da conta e grava a data de pagamento
(a data do lançamento, se você não informar outra). **Pendente** não mexe no saldo.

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

## 4. Eventos

**Eventos** agrupam as contas de um acontecimento com começo e fim: uma viagem, uma
festa, um casamento, uma reforma, um curso, um evento da empresa ou um projeto pessoal.
O evento **não muda nada** no fluxo financeiro — cada conta continua indo para a conta,
a categoria e o centro de custo de sempre, e aparece em Lançamentos como qualquer outra.
Ele só acrescenta uma camada de acompanhamento: **quanto já foi gasto**, **quanto ainda
está pendente** e **quanto falta do orçamento** que você previu.

### Como criar um evento

Há três caminhos, todos para a mesma tela (`/eventos/novo`):

- menu lateral → **Eventos** → **+ Novo evento**;
- botão **+ Novo** no topo → **Novo evento**;
- em **Lançamentos**, na faixa **Eventos** acima dos filtros, no botão **+ Novo evento**.

No formulário você informa:

| Campo | Para que serve |
|---|---|
| **Nome** | o que identifica o evento, por exemplo "VIAGEM A PARIS" (segue a preferência de maiúsculas/minúsculas do seu perfil) |
| **Tipo** | viagem, festa/comemoração, casamento, obra/reforma, curso/estudo, corporativo, projeto pessoal ou outro — define o ícone dos cartões |
| **Situação** | Planejado (ainda vai começar), Em andamento (padrão), Encerrado ou Cancelado |
| **Início / Fim** | o período do evento; o sistema mostra "começa em X dias", "termina em X dias" ou "encerrado" |
| **Orçamento** | quanto você pretende gastar no total (opcional; sem ele o evento acompanha só o gasto) |
| **Observação** | uma linha livre, por exemplo "passagens, hotel e passeios" |

### Lançar uma conta dentro do evento

Na tela do evento, o botão **+ Conta deste evento** abre o formulário de lançamento já
com o evento marcado — aparece o aviso verde "Lançando dentro do evento". Basta
preencher descrição, valor, conta, categoria e salvar: o lançamento entra normalmente em
**Lançamentos** e nas contas, e já fica vinculado ao evento.

Você também pode marcar o evento em qualquer lançamento comum: no formulário existe o
campo **Evento** (opcional). E, na tela do evento, o atalho **Ver em Lançamentos** abre a
lista já filtrada.

### Acompanhar

A tela **Eventos** mostra um cartão por evento com gasto, orçamento, disponível (ou
"excedeu", em vermelho quando passa do orçamento), a barra de uso do orçamento e quantos
lançamentos estão vinculados. No topo, os totais: eventos ativos, orçamento previsto, já
gasto e ainda disponível. As abas **Todos / Em andamento / Planejados / Encerrados /
Cancelados** filtram a lista.

Dentro do evento você vê as métricas (gasto, orçamento, disponível e nº de lançamentos),
a **barra de uso**, a tabela das contas com data, vencimento, categoria, conta, status e
valor, e o bloco **Gastos por categoria** com a fatia de cada categoria no total.

### Filtro de evento em Lançamentos

Acima dos filtros de Lançamentos existe a faixa **Eventos**, com uma "pill" para cada
evento ativo (nome, gasto e orçamento) e a opção **Todos os lançamentos**. Clicar em um
evento filtra a lista inteira por ele; o evento escolhido também aparece no seletor
**evento** do formulário de filtros e em um chip ao lado dos demais filtros, que pode ser
removido em **Limpar filtros**. Cada linha mostra a etiqueta do evento ao lado da
descrição, então dá para ver de qual viagem/obra aquela conta é.

### Encerrar, reabrir e excluir

Quando o evento termina, use **Encerrar evento** na tela dele: ele sai da faixa de
Lançamentos (que só mostra os ativos), fica na aba **Encerrados** e continua consultável.
**Reabrir evento** devolve para "Em andamento". **Excluir** apaga apenas o evento: os
lançamentos continuam existindo, apenas deixam de estar vinculados.

## 5. Cartão de crédito e fatura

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

## 6. Importação em lote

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

## 7. Categorias, formas de pagamento e centros de custo

- **Categorias** (`/categorias`): agrupam receitas e despesas. Podem ser desativadas
  sem perder o histórico.
- **Formas de pagamento** (`/formas-pagamento`): PIX, boleto, débito em conta, cartão
  de crédito, dinheiro etc. Crie as suas quando precisar.
- **Imóveis e centros de custo** (`/centros-custo`): separam gastos por imóvel, obra,
  empresa ou projeto. O endereço pode ser preenchido pelo **CEP**, com busca em duas
  APIs (se uma falhar, a outra responde).

## 8. Investimentos
`/investimentos` reúne as aplicações: CDB, CDI, Tesouro, fundos e o que você cadastrar
em **Tipos de investimento**. A tela mostra **todas as contas de investimento, uma
embaixo da outra, com todas as aplicações dentro de cada conta** — nada fica escondido.
Cada aplicação guarda valor investido, data, taxa contratada e período.

### Atualizar valor: 1.000 → 1.002 e o sistema se ajusta
Cada aplicação tem o campo **Atualizar valor** já preenchido com o valor de hoje. Digite
o valor que aparece no extrato ou no app do banco e clique em **Salvar**:

1. o sistema calcula a diferença (`1.002,00 − 1.000,00 = +2,00`);
2. grava a diferença como **rendimento do mês** (não como novo aporte);
3. mostra no aviso: *R$ 1.000,00 → R$ 1.002,00 (+R$ 2,00, 0,20% no mês de dezembro)*;
4. guarda uma linha no histórico com **valor anterior, valor novo, diferença,
   percentual e observação** — dá para auditar depois.

Digite do jeito que preferir: `1002`, `1.002,00` ou `1.002`. Dois ajustes no mesmo mês
somam (1.000 → 1.002 → 1.005 fica **+5,00** no mês).

- **Rendimento do mês**: o cartão do topo mostra quanto rendeu no mês e o **percentual**
  sobre a posição do início do mês. Cada conta e cada aplicação também mostram o seu
  percentual, para acompanhar mês a mês.
- **Conta sem aplicação detalhada**: se você só usa a conta de investimento com saldo
  (sem cadastrar CDB por CDB), o formulário aparece no bloco da própria conta e o saldo
  é atualizado com a diferença. Se a conta **tem** aplicações, atualize em cada uma
  delas — o sistema avisa em vez de duplicar.
- **Aplicação em outra moeda** (dólar, euro, cripto): o valor de hoje é recalculado pela
  cotação, então o campo manual fica bloqueado com a explicação. Para o que realmente
  entrou, use **Registrar rendimento**.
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

### Relatório de investimentos
O botão **Relatório** (ou `/investimentos/relatorio`) abre a visão da carteira para
conferir e imprimir:

- **filtros** de período (de/até, com atalhos de mês), conta e tipo de investimento;
- **resumo**: valor investido, posição atual, rendimento acumulado e rendimento do
  período com percentual;
- **mês a mês**: rendimento lançado em cada mês, com percentual;
- **por investimento**: posição, rendimento acumulado, rendimento do mês e taxa;
- **avaliações**: as atualizações de valor feitas na tela, com antes, depois e diferença;
- **Imprimir** gera a versão em papel/PDF só com o relatório.

### Histórico de uma aplicação
Em **Histórico** (`/investimentos/{id}/historico`) ficam os rendimentos lançados e
também as **atualizações de valor**, com data, valor anterior, valor novo e diferença.

## 9. Patrimônio

`/patrimonio` fica no menu **Investimentos**, abaixo de *Tipos de investimento*, e
acompanha os bens que não são aplicação financeira: casa, apartamento, terreno, lote,
carro, moto, máquina, joias e o que você cadastrar.

**Cadastrar um bem.** Informe o nome (ex.: *LOTE NO JARDIM DAS ACÁCIAS*), o tipo e o
**valor do bem**. A forma de pagamento é **à vista** (o valor já está registrado) ou
**a prazo**: aí você informa o número de parcelas, o primeiro vencimento e a conta que
vai pagar — o sistema cria as parcelas em **Lançamentos**, todas **pendentes**, com a
descrição `NOME - PARCELA 1/12`. Elas aparecem na lista para você dar baixa mês a mês.
Para imóvel, há campos opcionais de **endereço**, **matrícula/registro** e **escritura**.

**Rendimento esperado.** Diga quanto espera ganhar com o bem, escolhendo **semanal**,
**mensal** ou **anual**, em **percentual** ou em **valor**. O sistema converte para ano
(semanal × 52, mensal × 12) e projeta a valorização em juros simples.

O campo **Quanto espera ganhar** aceita número decimal simples, **sem máscara de
centavos**: digite `10` para 10%, `10,5` para 10,5% e `600` para R$ 600,00 (quando a
opção é *Valor em reais*). O mesmo vale para o **Limite** do aviso de teto. Se você
digitar um número já formatado como dinheiro (1.000.000,00) no modo percentual, o
sistema avisa e pede o número certo em vez de gravar 1.000.000%.

**Editar um bem.** Em `/patrimonio` use **Editar** no cartão do bem (ou abra a ficha e
clique em Editar). Você pode trocar o valor do bem, mudar o rendimento de percentual
para valor (e voltar), trocar o período, o teto e os dados do imóvel. Os blocos que não
se aplicam — parcelas quando a compra é à vista, dados do imóvel quando o bem é veículo
— ficam desabilitados no envio, então não travam o botão **Salvar alterações**.

**Vincular lançamentos.** Em **Lançamentos**, o campo **Patrimônio (opcional)** amarra a
despesa ou a receita ao bem. O papel vem do tipo do lançamento:

| Lançamento | Papel no patrimônio | Efeito no total investido |
| --- | --- | --- |
| Despesa (muro, escritura, reforma) | Custo extra | **soma** |
| Receita (aluguel, venda parcial) | Receita do bem | **abate** |
| Parcela da compra a prazo | Parcela da compra | **não soma** (o valor de compra já está no bem) |

Assim, um lote comprado por R$ 10.000 com R$ 4.000 de muro aparece como
**R$ 14.000 investidos** — o número que serve de base para uma futura venda.

**Teto de investimento.** No cadastro você define quando quer ser avisado: um percentual
sobre o valor do bem (ex.: avisar quando o investido passar **10%**) ou um valor fixo.
Ao atingir, o cartão do bem fica destacado, aparece um aviso no topo da tela e o sino
de notificações recebe *Teto do patrimônio atingido* (uma vez por dia por bem).

**Relatório.** `/patrimonio/relatorio` mostra, bem por bem: valor de compra, custos,
receitas, total investido, retorno esperado (% ao ano), valorização anual, projeção de
12 meses, **média sugerida de venda** e situação — com totais e um resumo por grupo
(imóveis, veículos, outros). O botão **Imprimir** gera a versão em papel ou PDF.

**No painel.** O dashboard ganhou o bloco **Patrimônio — resultado dos bens** com total
investido, gastos, receitas e projeção de 12 meses, para acompanhamento rápido.

## 10. Relatórios

`/relatorios` monta o resumo por período com filtros de conta, categoria e centro de
custo, e permite exportar em **CSV** para abrir no Excel.

## 11. Transferências

`/transferencias/nova` move dinheiro entre contas do próprio usuário (ex.: conta
corrente → poupança). Gera dois lançamentos internos ligados pelo mesmo identificador
e **não** conta como receita nem despesa.

## 12. Painel do usuário, notificações e 2FA

No canto direito do topo ficam duas peças novas: o **sino de notificações** e o
**chip do usuário** (a inicial em círculo com o seu nome). O bloco de usuário que
antes aparecia no pé da barra lateral foi transferido para cá — a barra ficou só com
a navegação e os atalhos de Suporte, Manual e Sair.

### O sino de notificações

O número vermelho no sino é a quantidade de avisos não lidos. Ao clicar, abre o painel
com os últimos avisos; cada linha tem uma bolinha colorida que indica a gravidade
(azul informativo, verde boa notícia, amarelo atenção, vermelho urgente). Clicar em um
aviso abre a tela relacionada e já marca como lido; **Marcar todas como lidas** zera o
contador de uma vez. No pé do painel ficam **Ver todas** (a caixa de entrada completa,
em `/notificacoes`) e **Personalizar** (as preferências, em `/perfil?tab=notificacoes`).

A caixa de entrada tem filtro **Todas / Não lidas**, ação de marcar cada aviso como
lido, **Marcar todas** e **Limpar caixa**. Nada é enviado por e-mail enquanto o
servidor de e-mail não estiver configurado: tudo aparece dentro do sistema.

### O que o sistema avisa

| Aviso | Quando aparece | Padrão |
| --- | --- | --- |
| Resumo de pendências | Uma vez por dia, somando o que há para pagar e para receber; vira **urgente** se algo já atrasou | ligado |
| Vencimentos | Avisa 2 dias antes, no dia e, se você quiser, todos os dias depois até dar baixa | ligado |
| Fatura do cartão | Quando o vencimento da fatura em aberto se aproxima | ligado |
| Dólar do dia | Resumo diário com dólar e euro em real | ligado |
| Alerta de cotação | Dólar passou do **teto** ou caiu abaixo do **piso** que você definiu | ligado (teto R$ 6,00 / piso R$ 4,80) |
| Alta e baixa de investimento | Rendimento passou de +10% ou caiu abaixo de −10% do valor aplicado | ligado (10% para cada lado) |
| Saldo baixo | Conta ficou abaixo do saldo mínimo que você definiu | ligado, sem valor mínimo |

Cada aviso tem uma **chave de deduplicação**: o mesmo alerta do mesmo dia não se
repete, mesmo que você abra o sistema dez vezes. A checagem roda ao carregar as telas,
no máximo a cada 5 minutos; ao salvar as preferências ela roda na hora, para o efeito
aparecer imediatamente. **Enviar aviso de teste** cria um aviso de exemplo para você
conferir o sino.

### Configurações e personalize: MAIÚSCULAS ou minúsculas

Em **Meu painel → Meus dados**, no bloco **Configurações e personalize**, você escolhe
como os textos são gravados: **MAIÚSCULAS (padrão)** ou **minúsculas**. A preferência
vale para a descrição e a observação dos **lançamentos**, o **nome e os dados do
patrimônio**, **contas**, **categorias**, **centros de custo**, **formas de pagamento**
e **tipos de investimento**.

A tela mostra um exemplo de cada opção antes de salvar. A escolha é gravada em
`users.text_case` (`upper`/`lower`) e passa a valer imediatamente: os campos já
convertem o que você digita e o servidor normaliza de novo ao gravar (importação de
extrato e duplicação incluídas). E-mails, senhas, datas, valores e percentuais não
mudam — a regra é só para texto.

### Alterar a senha

Em **Meu painel → Alterar senha** (`/perfil?tab=senha`) você informa a senha atual, a
nova e a repetição. A nova precisa ter pelo menos 8 caracteres, com letras e números,
e ser diferente da atual. O botão **mostrar** exibe o que foi digitado em cada campo.
A troca fica registrada na auditoria e atualiza a data da última alteração de senha.

### Verificação em duas etapas (2FA)

Em **Meu painel → Segurança (2FA)** você liga o segundo fator em três passos:

1. clique em **Ativar verificação em duas etapas** — o sistema gera a chave;
2. abra o aplicativo autenticador (Google Authenticator, Microsoft Authenticator,
   Authy, 1Password, Bitwarden) e leia o **QR code** ou digite a **chave** mostrada
   (dá para copiar com o botão **Copiar**);
3. digite o código de 6 dígitos e confirme.

A partir daí o login pede a senha e o código. Depois da senha você tem **5 minutos**
para digitar o código; passado esse tempo, é preciso entrar de novo. Para desativar,
informe sua senha atual — assim ninguém desliga a proteção sabendo só a senha da
sessão aberta. O menu do usuário mostra o selo **ativo** ao lado de "Verificação em
duas etapas" quando ela está ligada.

## 13. Planos e código promocional

Todo cadastro entra no **Plano Livre**: todas as funcionalidades liberadas, sem custo,
com **60 dias corridos** de uso. Quem se cadastra depois entra do mesmo jeito. O prazo
aparece no topo do painel e em **Meu painel → Meu plano**.

### O que o plano controla

| O plano define | Onde você vê |
| --- | --- |
| Quais módulos abrem (Lançamentos, Contas, Investimentos, Patrimônio, Relatórios...) | menu lateral e telas |
| Até quando o acesso vale | **Meu plano** (dias restantes e data de expiração) |
| Valor e periodicidade (para planos pagos) | **Administração → Planos** |

O menu esconde o módulo que o plano não libera. Se você abrir o endereço direto, o
sistema mostra a tela **Módulo não incluído**, com a lista do que está liberado e o
campo do código promocional. **Perfil**, **Manual** e **Notificações** ficam sempre
acessíveis, mesmo com o plano vencido.

### Ver o seu plano

Em **Meu painel → Meu plano** aparecem o nome do plano, os dias restantes, a data de
expiração, os módulos liberados, o histórico de planos e os códigos que você já recebeu.
O popover do usuário (canto superior direito) mostra a mesma linha de resumo.

### Usar o código promocional

1. Receba o código de **6 caracteres** (letras e números) do administrador.
2. Abra **Meu painel → Meu plano** e digite no campo **Código promocional**.
3. Confirme em **Aplicar código**.

O código soma o prazo ao que você já tem quando é o mesmo plano (60 dias + 60 dias = 120
dias) ou troca o plano quando é outro. Cada código é pessoal e serve uma vez. Se o prazo
acabou, o sistema abre a tela **Seu período de uso terminou**: nada é apagado, e o
código devolve o acesso na hora.

### Para o administrador

Em **Administração → Planos**:

- **Plano Livre** — o plano padrão, com todas as funcionalidades. Não pode ser
  desativado nem excluído; o prazo em dias pode ser alterado.
- **Novo plano** — nome, descrição, valor, periodicidade (mensal, anual, vitalício ou
  gratuito), prazo em dias (ou indefinido) e os módulos liberados por checkbox.
- **Prazo em lote** — reaplica o prazo do plano a todos os usuários dele, contando de hoje.
- **Campanha de voucher** — ligue **Habilitar voucher promocional** para gerar um código
  por usuário do plano livre. O resgate pode valer o prazo do plano (padrão) ou um número
  de dias definido na campanha; a **validade do código** (em dias) é opcional.
- **Compartilhar** — **Copiar texto** monta a mensagem pronta (nome, plano, código e
  link) para colar no WhatsApp ou e-mail; **Enviar por e-mail** abre o cliente de e-mail
  do computador (o envio automático depende do SMTP configurado no servidor).
- **Exportar CSV** — lista todos os códigos com usuário, status e validade.
- **Usuários** — em `/admin/usuarios/{id}` o painel **Assinatura do usuário** mostra o
  plano atual, os módulos e o histórico, e permite aplicar um plano com prazo próprio.

Administração nunca é limitada por plano: superadministrador e quem tem acesso ao painel
administrativo continuam vendo tudo, independentemente do prazo.

## 14. Funcionalidades extras e Leitura com IA

**Módulo** é o que você pode abrir (Lançamentos, Contas, Investimentos...).
**Funcionalidade extra** é um recurso dentro do sistema, com **cota mensal** e liberação
separada — hoje existe uma: a **Leitura de documentos com IA**.

### Leitor padrão (sem IA) — sempre disponível

No formulário de lançamento, o cartão **Ler documento** aceita foto, print ou arquivo.
O leitor padrão roda **no seu próprio navegador** e não envia a imagem para nenhum
serviço externo. Ele:

- lê o **código de barras** (boleto), a **linha digitável**, o **QR Code da NFC-e** e a
  **conta de consumo** (energia, água, gás), com validação de dígito verificador;
- faz OCR do texto para achar valor, vencimento, CNPJ e a forma de pagamento;
- entende **pagamento dividido**: crédito de R$ 44,44 + PIX de R$ 44,43, por exemplo;
- marca de onde veio cada campo (código, texto ou IA) no chip ao lado do valor;
- deixa **vazio e destacado** o campo que não conseguiu reconhecer — nada é chutado.

#### O motor de leitura

| Etapa | O que acontece |
| --- | --- |
| PDF | primeiro tenta o **texto do PDF**; se for digitalizado, a 1ª página é desenhada em imagem |
| Foto | é endireitada pela orientação da câmera e reduzida para ~1600 px no lado maior |
| Código | **zxing-wasm** procura QR Code e código de barras na imagem inteira, na metade de cima e na metade de baixo |
| Texto | **PaddleOCR (PP-OCRv6 tiny)** com `onnxruntime-web` devolve as linhas, a caixa e a confiança de cada uma |
| Interpretação | o PHP recebe as linhas e monta valor, data, estabelecimento, CNPJ, pagamentos e chave |

Os modelos (`PP-OCRv6_tiny_det.ort`, `PP-OCRv6_tiny_rec.ort`), o dicionário, o
`ort-wasm-simd-threaded.wasm`, o leitor de códigos e o `pdf.js` ficam em
`public/assets/ocr/v6-tiny/`, **servidos pelo próprio SOMASE** com cache de um ano.
Não há download de modelos de CDN: depois da primeira leitura, tudo fica no cache do
navegador e o leitor continua funcionando mesmo em rede restrita. O `Tesseract` deixou
de ser o motor principal — fica apenas como **reserva** se o PaddleOCR não carregar.

#### Como o cupom é interpretado

- **Texto sujo** — `Rs`, `R$`, `R $` e `RS` viram `R$`; `NOme`, `N0me` e `Nome` viram
  `Nome`; dois-pontos colado (`NOME:SUPERMERCADO`) é separado. Dentro de campos
  numéricos, `O`, `l`, `I`, `S` e `B` viram `0`, `1`, `1`, `5` e `8`; fora deles, o
  texto é preservado.
- **Estabelecimento** — vem da linha `Nome:`; se não houver, da consulta de CNPJ; se
  também não houver, da primeira linha plausível (duas ou mais palavras de 3+ letras).
  Linhas de rodapé, endereço e "CNPJ" nunca viram nome.
- **Data** — só é aceita dentro de ±400 dias; horário e número de cupom não são confundidos.
- **Pagamentos** — cada forma e cada valor são lidos na própria linha ou na linha vizinha
  (crédito em uma linha e valor na seguinte), sem duplicar a 2ª via e sem repetir o total.
- **Total** — pelos rótulos (`TOTAL`, `VALOR A PAGAR`) ou pela soma dos pagamentos.
- **Chave da NFC-e** — 44 dígitos com dígito verificador. Quando a foto corta a chave,
  o trecho visível é registrado e aparece o aviso **Chave da NFC-e cortada na foto**;
  o mesmo vale para QR Code ilegível.
- **Linha digitável** — validada pelo dígito verificador antes de preencher o valor.

#### Tempo da primeira leitura

A primeira leitura baixa os modelos (~20 MB) e inicializa o `onnxruntime-web`; as
seguintes usam o cache do navegador. Os modelos são **pré-carregados** quando o cartão
do leitor aparece na tela, com barra de progresso. O tempo é guardado no navegador: se
uma leitura passar de **12 segundos**, aparece o aviso de **aparelho lento**, com a dica
de usar foto mais nítida e boa luz — o motor **não** é trocado sozinho.

O **código** sempre vence o texto e a IA em valor e vencimento: se a foto diz R$ 1.000,00
mas o código de barras diz R$ 1.295,62, vale o código.

### Leitura com IA — funcionalidade paga

Com a funcionalidade liberada, aparece o selo **Leitura com IA** no cartão do leitor.
A imagem é enviada para a **Claude** (Anthropic) ou o **Gemini** (Google), que devolvem
os campos em JSON: valor, data, CNPJ, pagamentos, categoria sugerida e descrição.

| O que muda com a IA | Detalhe |
| --- | --- |
| Cupom amassado ou com pouca luz | reconhece melhor que o OCR do navegador |
| Campos reconhecidos | aparecem com o chip **da IA** |
| CNPJ | é conferido na base pública antes de preencher o nome |
| Cota | cada leitura consome 1 da cota mensal do seu plano ou campanha |
| Reserva | se o primeiro provedor falhar, o segundo assume automaticamente |
| Se os dois falharem | a cota é devolvida e o leitor padrão assume — você nunca fica sem |

O aviso de privacidade aparece no próprio cartão do leitor. Em **Meu painel → Meus dados**
você pode marcar **Não enviar documentos para a IA**: a funcionalidade continua no plano,
mas nenhuma imagem sai do servidor.

### Onde ver a sua cota

**Meu painel → Meu plano** mostra, em **Funcionalidades extras**, o que está liberado,
quantas leituras restam no mês e até quando vale (quando é campanha).

### Para o administrador

**Administração → Funcionalidades** (`/admin/funcionalidades`):

- **Interruptor geral** — desliga para todos, inclusive superadmin. É o botão de emergência;
  o leitor padrão continua funcionando.
- **Campanha por período** — libera para todos os usuários ou para um plano entre duas
  datas, com cota própria. É assim que o Plano Livre ganha a IA por tempo limitado sem
  virar plano pago.
- **Uma pessoa** — liberar, bloquear (o bloqueio vence plano e campanha) e definir cota.
- **Planos** — a seção **Funcionalidades extras** no formulário do plano marca o recurso
  e a cota mensal (vazio = sem limite).

**Administração → Leitura com IA** (`/admin/ia`):

- **Chave da API** — gravada **criptografada** (AES-256-GCM com o `APP_SECRET`); depois de
  salvar só o final aparece. A chave nunca vai para log, auditoria ou tela.
- **Prioridade e reserva** — o provedor de prioridade 1 é tentado primeiro; o outro entra
  como reserva.
- **Modelo e preços** — usados para estimar o custo de cada leitura no painel.
- **Orçamento mensal (US$)** — ao atingir o teto, a IA **pausa sozinha** e a administração
  recebe uma notificação.
- **Testar conexão** — envia uma imagem mínima e registra o resultado.

Chave definida no `.env` (`CLAUDE_API_KEY` / `GEMINI_API_KEY`) tem **prioridade** sobre a
salva no painel — útil para não guardar segredo no banco em produção.

### Ordem das regras

1. Interruptor geral (desliga para todos)
2. Orçamento mensal estourado (pausa a IA)
3. Módulo de Lançamentos bloqueado no plano
4. Ajuste do usuário (bloqueio vence tudo)
5. Campanha vigente (todos ou um plano)
6. Funcionalidade marcada no plano
7. Sem nada disso: **negado** — e o leitor padrão continua disponível

## 15. Suporte, manual e privacidade

- **Manual**: esta página, sempre atualizada junto com o sistema.
- **Suporte técnico**: abre o canal de atendimento (`/_suporte.php`).
- Seus dados ficam isolados por usuário; ninguém vê lançamentos de outra conta.

## 16. Perguntas frequentes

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

**Por que o sino não mostra nada?** Ou está tudo lido, ou não há nada a avisar. Clique
em **Personalizar** e use **Enviar aviso de teste** para conferir que o painel funciona.

**Perdi o celular do 2FA.** Peça ao administrador para desativar o segundo fator em
`/admin/usuarios`; depois entre com a senha e configure de novo.

## 17. Histórico de versões
- **0020 · ajuste de 05/12** — **Investimentos com todas as contas e valor atualizado à mão**.
  `/investimentos` passou a listar **uma conta de investimento embaixo da outra**, com
  todas as aplicações dentro de cada uma, e cada aplicação ganhou o campo **Atualizar
  valor**: digitar o valor de hoje (`1.000 → 1.002`) grava a diferença como **rendimento
  do mês** (`+R$ 2,00`, `0,20%`) em vez de criar um novo aporte. Conta de investimento
  sem aplicação detalhada também pode ser atualizada pelo saldo (a diferença entra como
  movimento do tipo investimento). O topo mostra o **rendimento do mês com percentual**
  e cada conta/aplicação mostra o seu. Nova tela **Relatório de investimentos**
  (`/investimentos/relatorio`) com filtros de período, conta e tipo, resumo, mês a mês,
  posição por aplicação, avaliações e impressão. O **Histórico** da aplicação lista os
  rendimentos e as atualizações de valor. Migration **0020**: tabela
  `investment_valuations` (valor anterior, novo, diferença, percentual do mês, mês de
  referência, origem e observação), com versão PostgreSQL e SQL avulso.
- **0019 · ajuste de 04/12** — **Leitor gratuito trocado de motor**. O `Tesseract` saiu do
  caminho principal: a leitura de texto agora usa **PaddleOCR (PP-OCRv6 tiny)** com
  `onnxruntime-web`, e os códigos (QR Code, ITF do boleto, linha digitável) usam
  **zxing-wasm**. Modelos, dicionário, `wasm` e `pdf.js` passam a ser **servidos pelo
  próprio site** em `public/assets/ocr/v6-tiny/` (cache de um ano, sem CDN de modelos),
  com pré-carga e barra de progresso ao abrir o cartão do leitor e aviso de **aparelho
  lento** acima de 12 segundos. A interpretação no PHP ficou tolerante: `Rs` → `R$`,
  `NOme` → `Nome`, dois-pontos colado, `O/l/I/S/B` só em campos numéricos, estabelecimento
  pela linha `Nome:` ou por nome plausível, pagamentos pareados com a linha vizinha sem
  duplicar a 2ª via, total por rótulo ou soma, e **aviso de chave da NFC-e cortada**.
  Sem migration: o schema continua em **0019**.
- **0019 · ajuste de 03/12** — **Funcionalidades extras** e **Leitura de documentos com IA**.
  Nova camada genérica, separada dos módulos: cada funcionalidade começa **desligada**,
  tem **cota mensal** e pode ser liberada por plano, por **campanha com prazo** (todos os
  usuários ou um plano) ou por **usuário**, com bloqueio e interruptor geral. O **leitor
  padrão** foi reescrito e continua sem IA e sem custo: lê boleto, linha digitável, QR Code
  da NFC-e, conta de consumo (48 dígitos convertida para 44), faz OCR em camadas e entende
  **pagamento dividido** (crédito + PIX), com o chip da origem de cada campo e o campo não
  reconhecido vazio e destacado. A **leitura com IA** (Claude ou Gemini, com reserva
  automática e volta ao leitor padrão em caso de falha) é funcionalidade paga, configurada
  em **Administração → Leitura com IA**: chave **criptografada** (AES-256-GCM com
  `APP_SECRET`, exibida mascarada), modelo, preços por milhão de tokens, prioridade,
  orçamento mensal em dólar (ao estourar, a IA pausa e a administração é notificada) e
  teste de conexão. Telas novas: **Administração → Funcionalidades** e **Leitura com IA**,
  seção **Funcionalidades extras** no formulário do plano, lista no **Meu plano** e opção
  **Não enviar documentos para a IA** em **Meus dados**. Migration **0019**: `app_settings`,
  `ai_providers`, `plan_features`, `feature_overrides`, `feature_usage`,
  `feature_usage_log` e `users.ai_opt_out`.
- **0018 · ajuste de 02/12** — Módulo **Eventos**: agrupar as contas de uma viagem, festa,
  casamento, obra, curso, evento corporativo ou projeto, com período, **orçamento**,
  situação (planejado, em andamento, encerrado, cancelado) e observação. O lançamento
  continua entrando normalmente em contas, categorias e centros de custo — o evento é uma
  camada de acompanhamento com **gasto**, **pendente**, **disponível**, **barra de uso do
  orçamento** e **gastos por categoria**. Acesso pelo menu lateral **Eventos**, pelo botão
  **+ Novo** (que virou um menu de atalhos: novo lançamento, novo evento, nova conta, novo
  patrimônio) e pela faixa **Eventos** na tela de Lançamentos, que filtra a lista por
  `?evento=ID`, mostra o chip do evento e a etiqueta em cada linha. O formulário de
  lançamento ganhou o campo opcional **Evento** e o aviso "Lançando dentro do evento"
  quando aberto por `?evento=`. Migration **0018**: tabela `events` e coluna
  `transactions.event_id` (com índice); excluir um evento desvincula os lançamentos.
- **0017 · ajuste de 01/12** — Filtro de período em **Lançamentos**: os campos "de/até"
  foram trocados por um **seletor** com **Este mês** (padrão, abrindo nos débitos do mês),
  **Hoje**, **Esta semana**, **Últimos 3 meses**, **Personalizado** (revela De/Até) e
  **Todos os períodos**. O período é resolvido no servidor por `App\Support\DatePeriod`,
  aparece em um chip com rótulo legível, sobrevive à paginação e a links antigos com
  `date_from`/`date_to` (que passam a abrir como personalizado). **Limpar filtros** só
  aparece quando algo foge do padrão, e os atalhos "Ver gastos" (centros de custo) e "Ver
  atrasados" (painel) já apontam para o período certo. Sem migration: o schema permanece
  em **0017**.
- **0017** — Módulo **Planos** (Administração → Planos): o **Plano Livre** libera todas
  as funcionalidades para todos os cadastrados, com **60 dias corridos** concedidos na
  atualização; **planos personalizados** com nome, descrição, valor, periodicidade,
  prazo e módulos liberados por checkbox; **voucher promocional** de **6 caracteres
  alfanuméricos** gerado por usuário do plano livre (com prazo do plano ou dias
  definidos na campanha), compartilhamento por **copiar texto** ou e-mail e exportação
  em CSV; **trava por vencimento** (o sistema abre a tela de código promocional e nada
  é apagado) e **trava por módulo** (menu filtrado e tela "Módulo não incluído");
  campo de **código promocional** e aba **Meu plano** no perfil, com plano, dias
  restantes, expiração, módulos e histórico; painel de assinatura em `/admin/usuarios`.
  Tabelas novas: `plans`, `user_plans`, `vouchers`, `voucher_redemptions`,
  `plan_settings`. Administração nunca é limitada por plano.
- **0016 · ajuste de 30/11** — O campo **Status** do novo lançamento voltou a ser um
  seletor: continua vindo como **Pendente** (despesa) ou **Prevista** (receita), mas
  permite escolher **Paga/Recebida**, **Vencida/Atrasada** ou **Cancelada** antes de
  salvar. Ao escolher pago/recebido, o sistema grava a data de pagamento (a do
  lançamento, se não houver outra) e movimenta o saldo — a baixa pelo botão
  Pagar/Receber continua funcionando. Sem migration: o schema permanece em **0016**.
- **0016** — Caixa do texto por usuário: em **Meu painel → Meus dados → Configurações e
  personalize** você escolhe **MAIÚSCULAS (padrão)** ou **minúsculas** para todos os
  campos de texto (lançamentos, patrimônio, contas, categorias, centros de custo, formas
  de pagamento e tipos de investimento), com normalização no navegador e no servidor
  (`users.text_case`). Na mesma rodada, a **edição do patrimônio** foi corrigida: blocos
  ocultos (parcelas de compra à vista, dados do imóvel em veículo) não bloqueiam mais o
  envio do formulário, e o rendimento/teto passaram a usar **máscara decimal simples**
  (10 = 10%, 10,5 = 10,5%), sem o deslocamento de centavos que transformava 10 em 0,10.
- **0015** — Menu **Patrimônio** (Investimentos, abaixo de Tipos de investimento):
  cadastro de bens (imóvel, veículo, outro) com valor de compra, dados do imóvel
  (endereço, matrícula, escritura), compra à vista ou a prazo com geração automática das
  parcelas em Lançamentos, rendimento esperado (semanal, mensal ou anual; percentual ou
  valor), aviso de teto de investimento, vínculo de cada lançamento ao bem
  (`transactions.patrimony_id` + `patrimony_role`), total investido calculado em tempo
  real (bem + custos − receitas), projeção de 12 meses, média sugerida de venda,
  relatório de patrimônio e bloco de resultado no painel. Notificação diária quando o
  teto de um bem é atingido.
- **0014** — Barra de cotações no topo: dólar, euro e USDT em reais, com seta de alta,
  baixa ou estável, percentual de variação do dia e atualização automática a cada 5
  minutos (endpoint `/api/ticker`). A variação é calculada contra a abertura do dia,
  guardada em `exchange_rates` (`day_open_rate`, `day_open_date`, `previous_rate`,
  `change_pct`); sem migration aplicada a barra continua mostrando a cotação sem seta.
- **0013 · correção de 29/11** — Hierarquia das contas nos seletores: o filtro de
  Lançamentos (e formulários, transferências, importação, relatórios e investimentos)
  passou a listar a conta principal seguida das modalidades com **↳** e o tipo da
  conta; modalidades com nome repetido recebem o número da conta no rótulo e o
  cadastro de modalidade duplicada é bloqueado. Sem migration: o schema continua
  em **0013**.
- **0013** — Painel do usuário no topo (ao lado de Novo), sino de notificações com
  contador e painel, caixa de entrada em `/notificacoes`, troca de senha dentro do
  painel, verificação em duas etapas (TOTP) com QR code e chave copiável, e
  preferências de notificação: resumo diário do dólar, alerta de cotação com teto e
  piso, alta e baixa de investimento, vencimentos com antecedência configurável e
  repetição diária, alerta de saldo baixo e resumo forte de pendências.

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

## 18. Como manter este manual

Quem altera o sistema (pessoa ou agente) segue esta ordem:

1. implementar a funcionalidade e os testes;
2. **atualizar este arquivo**: a seção do módulo afetado, o texto da tela e o
   **Histórico de versões** com a nova migration;
3. rodar `php tests/FeaturesTest.php` — ele confere se a versão atual do schema
   aparece no histórico deste manual e se as seções obrigatórias existem;
4. só então commitar e publicar.

O arquivo vive em `docs/MANUAL.md` e é lido pelo `ManualController` em `/manual`.
Não edite o HTML da página: ele é gerado a partir deste markdown.
