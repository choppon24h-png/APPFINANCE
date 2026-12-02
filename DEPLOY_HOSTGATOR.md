# Deploy no HostGator (cPanel) — hospedagem compartilhada

Este projeto foi desenhado para rodar em hospedagem compartilhada, sem SSH e
sem precisar rodar `composer install` no servidor. Siga os passos abaixo.

## 1. Envie os arquivos

1. Acesse o **cPanel** > **Gerenciador de Arquivos**.
2. Entre na pasta raiz do domínio (geralmente `public_html`, ou a pasta do
   subdomínio/addon domain que você for usar).
3. Envie o `.zip` deste projeto e clique com o botão direito nele > **Extrair**.
4. Ative "mostrar arquivos ocultos" nas configurações do Gerenciador de
   Arquivos para confirmar que o `.htaccess` da raiz foi extraído (ele começa
   com ponto e fica invisível por padrão).

Ao final, `public_html` deve conter diretamente `app/`, `public/`, `routes/`,
`.htaccess`, `composer.json` etc — **não** uma subpasta extra.

## 2. Crie o banco de dados

1. cPanel > **Bancos de Dados MySQL**.
2. Crie um banco (ex: `seuusuario_appfinance`) e um usuário com senha forte.
3. Adicione o usuário ao banco com **todos os privilégios**.

Anote banco, usuário e senha — no HostGator eles vêm sempre prefixados com o
seu usuário cPanel (ex: `chguser_appfinance`).

## 3. Configure o `.env`

1. No Gerenciador de Arquivos, renomeie `.env.example` para `.env`.
2. Edite e preencha:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://seu-dominio.com.br
APP_SECRET=gere_uma_string_aleatoria_de_32_caracteres

DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=seuusuario_appfinance
DB_USERNAME=seuusuario_dbuser
DB_PASSWORD=sua_senha_forte
```

`APP_SECRET` não é decorativo: ele protege os scripts `_instalar.php` e
`_diagnostico.php` descritos abaixo. Gere algo aleatório, por exemplo com
`https://randomkeygen.com` (categoria "CodeIgniter Encryption Keys").

## 4. Instale as tabelas

Você tem duas opções — escolha uma:

**Opção A — pelo navegador (recomendado, não precisa de phpMyAdmin):**

Acesse `https://seu-dominio.com.br/_instalar.php?key=SEU_APP_SECRET`
(o mesmo valor que você colocou em `APP_SECRET` no `.env`). A página executa, em ordem alfabética, todas as migrations e seeds encontrados em `database/migrations/` e `database/seeds/`, incluindo as tabelas financeiras. **Apague o arquivo `public/_instalar.php` do servidor depois.**

**Opção B — via phpMyAdmin:**

**Opção B — um único arquivo SQL (mais rápido):**

1. cPanel > **phpMyAdmin**, selecione o banco criado.
2. Aba **Importar** > escolha `database/sql/somase_instalacao_completa.sql` > **Executar**.

Esse arquivo cria as 20 tabelas (incluindo a `0004`, de cadastro e login
social), carrega perfis, permissões, categorias e centros de custo padrão, e
termina com consultas de verificação. O usuário inicial é
`admin@example.com` / `Admin@123` — troque a senha no primeiro acesso.
**Ele apaga as tabelas existentes**, então use apenas em banco novo.

**Opção C — banco que já tem dados (produção):**

Importe `database/sql/somase_atualizar_banco.sql`. O script não apaga nada:
consulta o `information_schema` e só cria o que falta (colunas novas em
`users`, tabelas `user_identities` e `auth_attempts`, permissão
`access_admin_panel`). Pode ser executado quantas vezes quiser e funciona em
MySQL 5.7+/8 e MariaDB 10.3+, sem precisar de privilégio para criar
procedimentos.

**Opção D — migrations uma a uma (manual):**

1. `database/migrations/0001_core_schema.sql`
2. `database/migrations/0002_cnpj_lookup.sql`
3. `database/migrations/0003_finance_schema.sql`
4. `database/migrations/0004_user_registration.sql`
5. `database/seeds/0001_admin_seed.sql` e `database/seeds/0002_finance_seed.sql`

## 4.1. Pasta de logs (importante para investigar erros)

O sistema grava tudo em `storage/logs/` (`app-AAAA-MM-DD.log`,
`erros-AAAA-MM-DD.log` e `php_errors.log`). No Gerenciador de Arquivos,
confirme que `storage/logs` existe e está com permissão **755**.

Se a pasta não aceitar escrita, o PHP grava no diretório temporário do
servidor e os arquivos não aparecem no painel — a página `/_logs.php` avisa
quando isso acontece.

Para ler os logs sem SSH, acesse `https://seu-dominio.com.br/_logs.php`
(logado como administrador ou com `APP_SECRET`). A tela mostra os arquivos,
filtra por texto e por nível, baixa o log bruto e apaga arquivos com mais de
30 dias. Cada erro 500 exibe um **código de 8 caracteres**; informe esse
código na busca para achar a linha exata. **Apague `public/_logs.php` depois
de usar.**

### Suporte do usuário (`/_suporte.php`)

Envie também `public/_suporte.php`. É a tela que o usuário final abre pelo
link **Suporte técnico** no rodapé do menu quando um cadastro não aparece.
Ela não exige administrador e mostra: identificação da sessão, migrations
pendentes, contagem dos dados daquele usuário e o botão **Testar gravação no
banco** — que faz `INSERT` de uma conta temporária dentro de uma transação e
desfaz tudo, apontando a coluna ou tabela que falta.

Cada teste e cada cadastro (conta, lançamento, centro de custo, categoria,
investimento, forma de pagamento, tipo de investimento) gera um **código de 8
caracteres** no formato `A1B2C3D4`, exibido na mensagem de erro e gravado no
log nas linhas `*.inicio`, `*.ok` e `*.falhou`. Peça esse código ao usuário e
pesquise em `/_logs.php`.

Se o teste acusar `Unknown column 'investment_rate'` (ou outra coluna da
migration 0007), o banco está desatualizado: rode `/_atualizar.php` ou
importe `database/sql/somase_mysql_unico.sql`.

A migration **0008** (`0008_account_groups.sql`) adiciona `accounts.parent_id` e a
chave `fk_accounts_parent`: é o que permite agrupar corrente, poupança e investimento
dentro da mesma conta. Ela entra no `/_atualizar.php`, no `somase_atualizar_banco.sql`
e no `somase_mysql_unico.sql`; sem ela, o campo "Faz parte de outra conta?" não aparece
e o vínculo não é gravado.

A migration **0009** (`0009_credit_cards.sql`) libera o tipo `credit_card` em
`accounts.account_type`, cria `credit_limit`, `credit_available`, `card_last4`,
`card_brand` e `invoice_due_day` e a tabela `import_rules` (memória de categoria e
centro de custo da importação em lote). Sem ela, o cartão de crédito não aparece nos
tipos de conta e a importação não aprende as categorias.

Se o teste acusar `Integrity constraint violation: 1452 ... fk_accounts_user`,
a estrutura está certa mas a sessão é de um banco anterior: o `user_id` do
cookie não existe mais em `users`. Peça ao usuário para sair e entrar
novamente (a próxima página já faz isso sozinha, com aviso no login). Para
conferir os usuários e as linhas órfãs, rode `database/sql/diagnostico_usuarios.sql`
no phpMyAdmin — são apenas consultas. **Você pode manter
`public/_suporte.php` no servidor** — ela não expõe dados de outros usuários
— mas apague-a se preferir não divulgar a página.

## 5. Permissões de pastas

O PHP precisa gravar em `storage/` (sessões, logs, uploads). No Gerenciador
de Arquivos, clique com o botão direito em `storage` > **Permissions** e
defina `755` (recursivamente em `storage/logs`, `storage/sessions` e
`storage/uploads` também, se o "aplicar recursivamente" não fizer isso
automaticamente).

## 6. Versão do PHP e extensões

1. cPanel > **Selecionar Versão do PHP** (ou **MultiPHP Manager**).
2. Defina a versão para **PHP 8.1** ou superior.
3. Confirme que estas extensões estão ativas (normalmente já vêm ligadas):
   `pdo_mysql`, `mbstring`, `json`, `fileinfo`, `openssl`.

Você pode confirmar tudo isso pela própria aplicação — veja o próximo passo.

## 7. Confira com o diagnóstico

Acesse `https://seu-dominio.com.br/_diagnostico.php?key=SEU_APP_SECRET` para
ver versão do PHP, extensões, permissões de pasta e conexão com o banco numa
única tela. **Apague `public/_diagnostico.php` do servidor depois de usar.**

Para conferir o esquema e aplicar a atualização da etapa de acesso
(migration `0004_user_registration.sql`), abra `/_atualizar.php`:

- se você já estiver logado como administrador, a página abre direto;
- caso contrário, informe o `APP_SECRET` do `.env` no formulário.

Ela lista o que falta (tabelas `user_identities`/`auth_attempts`, colunas
`birth_date`, `auth_provider`, `avatar_url`, `email_verified_at`,
`terms_accepted_at`, `registration_ip` e a permissão `access_admin_panel`),
mostra os últimos erros do log e tem o botão **Aplicar atualização do banco**.
O comando é idempotente: pode repetir sem risco. **Apague `public/_atualizar.php`
depois de usar.**

> Sempre que enviar uma versão nova do código, rode essa página uma vez.
> Se o código estiver na frente do banco, o sistema mostra a tela
> "Banco de dados precisa ser atualizado" em vez de erro 500.

## 8. Acesse o sistema

Vá em `https://seu-dominio.com.br/login`.

- **E-mail:** `admin@example.com`
- **Senha:** `Admin@123`

> Troque essa senha assim que entrar (não há tela de "alterar senha" pronta
> no esqueleto — adicione uma, ou atualize a coluna `password` do usuário
> diretamente no banco com `password_hash()`).

## Como o roteamento funciona sem VirtualHost/SSH

1. O `.htaccess` da raiz redireciona tudo para a pasta `public/` — assim o
   *document root* pode continuar sendo `public_html` (comum em planos
   compartilhados, onde você não consegue apontar o domínio direto para uma
   subpasta).
2. O `.htaccess` dentro de `public/` redireciona tudo para `index.php`
   (front controller único).
3. `app/autoload.php` é um autoloader PSR-4 manual — **não depende do
   Composer estar disponível no servidor**. Este projeto não tem nenhuma
   dependência obrigatória em runtime, então nem é preciso enviar uma pasta
   `vendor/`.
4. As sessões PHP são salvas em `storage/sessions` (em vez do diretório
   temporário padrão do servidor), evitando problemas comuns de permissão em
   hospedagem compartilhada.
5. `app/`, `config/`, `database/` e `storage/` têm `.htaccess` próprios
   bloqueando acesso HTTP direto, como camada extra de proteção.

## Depois de instalar

- Apague `public/_instalar.php` e `public/_diagnostico.php`.
- Troque a senha do `admin@example.com`.
- Se não for usar multi-tenant, você pode remover `tenants`/`user_tenants`
  e as rotas de "selecionar empresa" (veja o `README.md`).

## Rodada 05/12/2026 — investimentos por conta, atualização de valor e relatório (0020)
`/investimentos` agora mostra **todas as contas com todas as aplicações**, cada uma com o
campo **Atualizar valor** (1.000 → 1.002 vira +R$ 2,00 / 0,20% no mês), o **rendimento do
mês** em percentual e o novo **Relatório de investimentos**.

1. **Banco**: a versão do código passou a ser `0020`. O sistema aplica sozinho ao abrir
   (com `AUTO_MIGRATE=true`); se preferir, rode
   `database/sql/atualizar_0020_valores_investimentos.sql` no phpMyAdmin, ou abra
   `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0020 pelo navegador.
   Arquivos da migration:
   - `database/migrations/0020_investment_valuations.sql`
   - `database/sql/atualizar_0020_valores_investimentos.sql` (idempotente, com conferência)
   - `database/postgresql/0020_investment_valuations.pg.sql` (quem migrar para PostgreSQL)
2. **O que a tabela guarda** — `investment_valuations`: valor anterior, valor novo,
   diferença, percentual da diferença, rendimento e percentual do mês, mês/ano de
   referência, origem (`manual`), observação e `investment_id` (nulo quando o ajuste é da
   conta inteira, sem aplicação detalhada). A migration só cria a tabela: **nenhum dado
   existente é alterado**.
3. **Arquivos alterados principais**: `app/Core/Schema.php` (0020),
   `public/_atualizar.php` (0020), `app/Models/InvestmentValuation.php` (novo),
   `app/Models/Investment.php`, `app/Services/{InvestmentPortfolio,InvestmentValuationService}.php`
   (novos), `app/Controllers/InvestmentController.php`, `routes/web.php`,
   `app/Views/investments/{index,report,history}.php`,
   `public/assets/css/app.css`, `tests/{InvestmentsTest,FeaturesTest}.php`,
   `docs/MANUAL.md`, `README.md`, `DEPLOY_HOSTGATOR.md`.
4. **Conferência**: abra `/investimentos`, confira os blocos por conta e o cartão
   **Rendimento do mês**. Digite o valor de hoje de uma aplicação (ex.: 1.000 → 1.002) e
   veja o aviso *"+R$ 2,00, 0,20% no mês"*. Depois abra `/investimentos/relatorio` e use
   **Imprimir**. No banco, `SELECT COUNT(*) FROM investment_valuations;` deve crescer a
   cada atualização.
5. **Permissões**: nada novo em pastas; o relatório usa apenas CSS de impressão.

## Rodada 04/12/2026 — leitor gratuito com PaddleOCR (sem migration)
O leitor padrão trocou de motor: **PaddleOCR PP-OCRv6 tiny** (`onnxruntime-web`) para o
texto e **zxing-wasm** para QR Code, ITF e linha digitável. Não há migration — o schema
continua em **0019**; a atualização é só de arquivos.

1. **Assets novos (~20 MB)** — envie a pasta inteira para
   `public/assets/ocr/v6-tiny/`:
   - `PP-OCRv6_tiny_det.ort` (1,8 MB), `PP-OCRv6_tiny_rec.ort` (4,4 MB),
     `ppocrv6_tiny_dict.txt`;
   - `ort-wasm-simd-threaded.wasm` (12 MB) e `ort-wasm-simd-threaded.mjs`;
   - `zxing_reader.wasm`, `pdf.min.js`, `pdf.worker.min.js` (pdf.js 3.11.174);
   - `somase-leitor.js` (bundle `window.SomaseLeitor`).
   No cPanel use **Gerenciador de Arquivos → Enviar** (ou FTP); o `.zip` do pacote
   `somase_deploy_2026-12-04.zip` já traz a pasta pronta. **Não** renomeie os arquivos:
   o bundle procura os nomes exatos e `ort.env.wasm.wasmPaths` aponta para
   `/assets/ocr/v6-tiny/`.
2. **`.htaccess`** — envie também `public/.htaccess` (ele declara
   `AddType application/wasm .wasm`, `application/octet-stream .ort` e cache de um ano
   para a pasta). Sem esses MIME, o Apache pode entregar o `.wasm` como texto e o leitor
   não inicializa.
3. **Arquivos alterados principais**: `public/assets/js/documents.js`,
   `app/Services/Documents/{TextExtractor,DocumentAnalyzer}.php`,
   `app/Controllers/DocumentController.php`, `tests/{DocumentsTest,FeaturesTest}.php`,
   `docs/MANUAL.md`, `README.md`, `DEPLOY_HOSTGATOR.md`.
4. **Não é preciso COOP/COEP** — o `onnxruntime-web` foi compilado para uma thread
   (`numThreads = 1`, provider `wasm`), então o leitor funciona no Apache compartilhado
   sem `Cross-Origin-Opener-Policy`/`Cross-Origin-Embedder-Policy`.
5. **Conferência**: abra `/lancamentos/novo`, role até **Ler documento** e veja a barra de
   progresso dos modelos. No console do navegador, `window.SomaseLeitor` deve existir e
   nenhuma requisição deve sair para CDN (`jsdelivr`, `huggingface`) — só para
   `/assets/ocr/v6-tiny/`. Teste com um cupom: valor, data, CNPJ, estabelecimento,
   categoria e pagamentos devem preencher em menos de 15 s na primeira leitura.
6. **Cache** — se o navegador já tinha o leitor antigo, force a atualização (Ctrl+F5) uma
   vez; o `service worker` ignora a pasta `assets/ocr/`.

## Rodada 03/12/2026 — funcionalidades extras e leitura com IA (0019)
O sistema ganhou a camada de **Funcionalidades** (`/admin/funcionalidades`) e a
**Leitura de documentos com IA** (`/admin/ia`), com cota mensal, campanha por prazo,
liberação por usuário, interruptor geral e orçamento em dólar. O leitor padrão continua
funcionando sem nenhuma chave.

1. **Banco**: a versão do código passou a ser `0019`. O sistema aplica sozinho ao abrir a
   primeira página (com `AUTO_MIGRATE=true`). Para controlar na mão, importe
   `database/sql/atualizar_0019_funcionalidades_ia.sql` no phpMyAdmin, ou abra
   `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0019 pelo navegador.
2. **Arquivos novos**:
   - `database/migrations/0019_features_ai.sql`
   - `database/sql/atualizar_0019_funcionalidades_ia.sql`
   - `database/postgresql/0019_features_ai.pg.sql`
   - `app/Support/Features.php`, `app/Services/FeatureService.php`
   - `app/Models/{Setting,PlanFeature,FeatureOverride,FeatureUsage,AiProviderConfig}.php`
   - `app/Services/Ai/*` (`KeyVault`, `AiSettings`, `AiDocumentReader`, `ClaudeProvider`,
     `GeminiProvider`, `DocumentAiPrompt`, `HttpJson`, `DocumentVisionProvider`)
   - `app/Controllers/{AdminFeatureController,AdminAiController}.php`
   - `app/Views/admin/{features,feature_show,ai}.php`
3. **Arquivos alterados principais**: `app/Core/Schema.php` (0019), `public/_atualizar.php`
   (0019), `routes/web.php`, `app/Views/layout/app_header.php` (menu),
   `app/Controllers/{AdminPlanController,ProfileController,DocumentController,TransactionController}.php`,
   `app/Views/admin/{plan_form,plans,user_show}.php`, `app/Views/profile/index.php`,
   `app/Views/transactions/_document_reader.php`, `public/assets/{js/documents.js,css/app.css}`,
   `docs/MANUAL.md`, `README.md`, `.env.example`.
4. **Chaves (opcional)**: sem chave, ninguém usa IA e o leitor padrão atende. Para ligar,
   abra **Administração → Leitura com IA**, cole a chave da Claude ou do Gemini, escolha o
   modelo, salve e clique em **Testar conexão**. Alternativa: `CLAUDE_API_KEY` /
   `GEMINI_API_KEY` no `.env` (tem prioridade sobre o painel).
5. **Liberar para alguém**: marque **Funcionalidades extras** no plano (com cota) ou crie
   uma **campanha** com data de início e fim em `/admin/funcionalidades`. Para o Plano
   Livre, a campanha é o caminho — não é preciso trocar o plano de ninguém.
6. **Custo**: preencha o preço por milhão de tokens de cada provedor e defina o
   **orçamento mensal** em dólar. Ao atingir o teto, a IA pausa e a administração recebe
   notificação; nada mais é cobrado.
7. **Conferência**: depois de importar, a consulta final deve mostrar
   `tabelas_0019 = 6`, `coluna_ai_opt_out = 1` e `provedores = 2`.

## Rodada 02/12/2026 — módulo de eventos (0018)
O sistema ganhou **Eventos** (`/eventos`): agrupar as contas de uma viagem, festa,
casamento, obra, curso ou projeto, com período, orçamento opcional e situação. O
lançamento continua indo para conta, categoria e centro de custo normalmente; o evento só
acrescenta o acompanhamento de gasto, pendente, disponível e gastos por categoria. O
acesso é pelo menu lateral **Eventos**, pelo botão **+ Novo** (agora um menu com novo
lançamento, novo evento, nova conta e novo patrimônio) e pela faixa **Eventos** em
Lançamentos. **Esta rodada tem migration.**
1. **Banco primeiro** (pode rodar duas vezes): envie e execute
   `database/sql/atualizar_0018_eventos.sql` no phpMyAdmin, ou abra
   `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0018 pelo
   `Schema::boot()`. A conferência final deve mostrar **`tabela_events = 1`** e
   **`coluna_event_id = 1`**.
2. **Arquivos novos**:
   - `database/migrations/0018_events.sql`
   - `database/sql/atualizar_0018_eventos.sql`
   - `database/postgresql/0018_events.pg.sql`
   - `app/Models/Event.php`
   - `app/Controllers/EventController.php`
   - `app/Views/events/index.php`, `app/Views/events/form.php`,
     `app/Views/events/show.php`
3. **Arquivos alterados principais**: `routes/web.php` (rotas `/eventos`),
   `app/Core/Schema.php` (0018), `public/_atualizar.php` (0018),
   `app/Support/PlanModules.php` (módulo `events` e rota `/eventos`),
   `app/Views/layout/app_header.php` (menu Eventos e menu **+ Novo**),
   `app/Controllers/TransactionController.php` (`?evento=ID`),
   `app/Views/transactions/index.php` (faixa de eventos, seletor e etiqueta),
   `app/Views/transactions/form.php` (campo **Evento** e aviso do evento),
   `app/Models/Transaction.php` (filtro/gravação de `event_id`),
   `app/Services/FinanceService.php` (grava e valida o evento),
   `public/assets/js/app.js` (popover do **+ Novo**),
   `public/assets/css/panel.css` (bloco "Eventos (0018)"),
   `docs/MANUAL.md`, `README.md`.
4. **Depois de subir**: abra `/eventos` → **+ Novo evento**, crie "VIAGEM A PARIS" com
   orçamento; use **+ Conta deste evento** para lançar uma despesa; volte em
   `/lancamentos` e confira a faixa **Eventos** filtrando a lista e a etiqueta na linha.
5. **Se aparecer "Banco de dados precisa ser atualizado"**: a 0018 não rodou. Execute o
   SQL avulso e recarregue — o script só cria a tabela `events` e a coluna
   `transactions.event_id`, sem apagar nada.
6. **Menu + Novo sem reação**: `app.js` em cache. Force a atualização (Ctrl+F5).
7. **Planos personalizados**: o módulo **Eventos** entrou no catálogo de módulos
   (`App\Support\PlanModules`, agora 10). Planos criados antes desta rodada guardam a
   lista de módulos escolhida e **não** incluem o novo módulo — abra
   **Administração → Planos**, edite o plano e marque **Eventos**. O Plano Livre
   (`modules NULL`) já libera tudo, sem precisar fazer nada.

## Rodada 01/12/2026 — filtro de período em Lançamentos (sem migration)
O filtro de `/lancamentos` deixou de ter "de/até" fixos: agora é um **seletor de
período** com **Este mês** (padrão, mostrando os débitos do mês), **Hoje**, **Esta
semana**, **Últimos 3 meses**, **Personalizado** (revela De/Até) e **Todos os períodos**.
**Esta rodada NÃO tem migration**: o schema continua em **0017** e não é preciso importar
SQL.
1. **Arquivos novos**:
   - `app/Support/DatePeriod.php` (resolve período, normaliza datas e monta os rótulos)
2. **Arquivos alterados principais**: `app/Controllers/TransactionController.php`
   (`index()` resolve o período e passa `periodoInfo`),
   `app/Views/transactions/index.php` (select `data-period-select`, bloco
   `data-period-custom`, chip do período, "Limpar filtros" só quando há filtro ativo),
   `public/assets/js/app.js` (`initPeriodFilter`),
   `public/assets/css/app.css` (`.period-select`, `.period-custom` e o ajuste em 640px),
   `app/Views/catalog/cost_centers.php` (link "Ver gastos" com `periodo=mes`),
   `app/Views/dashboard/index.php` (link "Ver atrasados" com `periodo=todos`),
   `docs/MANUAL.md`, `README.md`.
3. **Depois de subir**: abra `/lancamentos` e confira que a tela já vem em **Este mês** e
   **Despesas**; troque para **Hoje**, **Esta semana**, **Últimos 3 meses** e
   **Todos os períodos**; em **Personalizado** os campos De/Até devem aparecer
   preenchidos com o mês corrente.
4. **Se o seletor não recarregar sozinho**: o navegador ficou com o `app.js` em cache.
   Force a atualização (Ctrl+F5). Os campos De/Até continuam funcionando com o botão
   **Filtrar** mesmo sem JavaScript.
5. **Links antigos** com `date_from`/`date_to` (favoritos, relatórios, e-mails) continuam
   válidos: o sistema abre o filtro como **Personalizado** com as datas informadas.

## Rodada 30/11/2026 — módulo de planos e voucher promocional (0017)
O painel administrativo ganhou **Administração → Planos**: Plano Livre com todas as
funcionalidades para todos os cadastrados (60 dias concedidos na atualização), planos
personalizados com valor e módulos, **voucher promocional de 6 caracteres** por usuário,
campanha de compartilhamento (copiar texto, e-mail e CSV), trava por vencimento e por
módulo, campo de **código promocional** e aba **Meu plano** no perfil. **Esta rodada tem
migration.**
1. **Banco primeiro** (pode rodar duas vezes): envie e execute
   `database/sql/atualizar_0017_planos_vouchers.sql` no phpMyAdmin, ou abra
   `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0017 pelo
   `Schema::boot()`. A conferência final deve mostrar **`tabelas_0017 = 5`**,
   **`plano_livre = 1`** e **`usuarios_com_plano`** igual ao número de contas.
2. **Arquivos novos**:
   - `database/migrations/0017_plans_vouchers.sql`
   - `database/sql/atualizar_0017_planos_vouchers.sql`
   - `database/postgresql/0017_plans_vouchers.pg.sql`
   - `app/Support/PlanModules.php`, `app/Services/PlanService.php`
   - `app/Models/Plan.php`, `app/Models/UserPlan.php`, `app/Models/Voucher.php`
   - `app/Middlewares/PlanAccessMiddleware.php`
   - `app/Controllers/AdminPlanController.php`, `app/Controllers/PlanController.php`
   - `app/Views/admin/plans.php`, `app/Views/admin/plan_form.php`,
     `app/Views/plan/expired.php`, `app/Views/plan/no_access.php`
3. **Arquivos alterados principais**: `routes/web.php` (rotas e middleware),
   `app/Core/Schema.php` (0017), `public/_atualizar.php` (0017),
   `app/Views/profile/index.php` (aba **Meu plano**),
   `app/Views/admin/user_show.php` (assinatura do usuário),
   `app/Views/layout/app_header.php` (menu Planos e filtro por módulo),
   `public/assets/css/panel.css`, `public/assets/css/app.css`,
   `public/assets/js/app.js` (`initPlanShare`, `initPlanCodeInputs`),
   `app/Controllers/RegisterController.php` e `app/Controllers/OAuthController.php`
   (plano livre no cadastro).
4. **Depois de subir**: abra `/admin/planos`, confira o Plano Livre com 60 dias; ligue a
   campanha de voucher e use **Gerar códigos**; abra `/perfil?tab=plano` com um usuário
   comum e aplique o código.
5. **Se aparecer "Banco de dados precisa ser atualizado"**: a 0017 não rodou. Execute o
   SQL avulso e recarregue. Nada é apagado: o script só cria o que falta.
6. **E-mail do voucher**: o botão **Enviar por e-mail** abre o cliente de e-mail do
   computador (`mailto:`). O envio automático pelo servidor depende de SMTP configurado.

## Rodada 29/11/2026 — edição do patrimônio e caixa do texto (0016)
Correções pedidas em produção: **editar um bem do patrimônio voltou a salvar** (valor do
bem e troca do rendimento de percentual para valor), o **rendimento/teto** deixou de usar
a máscara de centavos (10 = 10%, não 0,10) e o usuário escolhe em **Meu painel → Meus
dados → Configurações e personalize** se os textos ficam em **MAIÚSCULAS (padrão)** ou
**minúsculas**. **Esta rodada tem migration.**
1. **Banco primeiro** (pode rodar duas vezes): envie e execute
   `database/sql/atualizar_0016_caixa_texto.sql` no phpMyAdmin, ou abra
   `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0016 pelo
   `Schema::boot()`. A conferência final deve mostrar **`colunas_0016 = 1`** e
   **`padrao_0016 = upper`**.
2. **Arquivos novos**:
   - `database/migrations/0016_user_text_case.sql`
   - `database/sql/atualizar_0016_caixa_texto.sql`
   - `database/postgresql/0016_user_text_case.pg.sql`
   - `app/Support/TextCase.php`
3. **Arquivos alterados principais**: `app/Views/patrimony/form.php` (blocos ocultos
   desabilitados e `data-decimal`), `app/Controllers/PatrimonyController.php` (força
   `installments = 1` à vista, valida percentual e aplica a caixa), `app/Views/profile/index.php`
   (bloco **Configurações e personalize**), `app/Controllers/ProfileController.php`
   (`savePreferences`), `routes/web.php` (`POST /perfil/configuracoes`),
   `app/Views/layout/app_header.php` (`data-text-case` no `<body>`),
   `public/assets/js/app.js` (`initDecimalInputs` e `initTextCase`),
   `app/Services/FinanceService.php`, `AccountController`, `CatalogController`,
   `PaymentMethodController`, `InvestmentTypeController` (normalização da caixa),
   `app/Core/Schema.php` e `public/_atualizar.php` (0016).
4. **Depois de subir**: abra `/patrimonio/1/editar`, troque o valor e o rendimento e
   salve; abra `/perfil?tab=dados` e alterne MAIÚSCULAS/minúsculas para conferir.
5. **Se a tela de perfil der erro 500**: a 0016 não rodou. Execute o SQL avulso e
   recarregue.
6. **Ajuste de 30/11 (sem migration)**: o campo **Status** do novo lançamento virou um
   seletor (padrão Pendente/Prevista, com Paga/Recebida disponível). Envie
   `app/Views/transactions/form.php`, `app/Services/FinanceService.php` e
   `public/assets/js/app.js`; o banco continua na 0016.

## Rodada 29/11/2026 — patrimônio dos bens (0015)
Menu **Patrimônio** (Investimentos → abaixo de Tipos de investimento) com cadastro de bens,
compra à vista ou a prazo (parcelas geradas em Lançamentos), rendimento esperado, aviso de
teto, vínculo de cada lançamento ao bem, relatório e bloco no painel. **Esta rodada tem
migration.**
1. **Banco primeiro** (pode rodar duas vezes): envie e execute
   `database/sql/atualizar_0015_patrimonio.sql` no phpMyAdmin, ou abra
   `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0015 pelo
   `Schema::boot()`. A conferência final deve mostrar **`tabela_patrimony = 1`** e
   **`colunas_patrimony = 2`**.
2. **Arquivos novos**:
   - `database/migrations/0015_patrimony_assets.sql`
   - `database/sql/atualizar_0015_patrimonio.sql`
   - `database/postgresql/0015_patrimony_assets.pg.sql`
   - `app/Models/Patrimony.php`, `app/Controllers/PatrimonyController.php`
   - `app/Views/patrimony/index.php`, `form.php`, `show.php`, `report.php`
3. **Arquivos alterados principais**: `routes/web.php` (`/patrimonio*`),
   `app/Views/layout/app_header.php` (item de menu), `app/Core/Schema.php` (0015),
   `public/_atualizar.php` (0015), `app/Services/FinanceService.php` (`patrimony_id` e
   `patrimony_role` no lançamento), `app/Models/Transaction.php` (gravação, JOIN e filtro),
   `app/Controllers/TransactionController.php`, `app/Views/transactions/index.php` (selo e
   filtro), `app/Views/transactions/form.php` (select **Patrimônio**),
   `app/Controllers/DashboardController.php` + `app/Views/dashboard/index.php` (bloco de
   resultado), `app/Services/NotificationService.php` (`alertasDePatrimonio`),
   `public/assets/css/panel.css`, `docs/MANUAL.md`, `README.md`.
4. **Conferência depois do deploy**:
   - `/patrimonio` abre com as métricas e o botão **Novo patrimônio**; o item aparece no
     menu abaixo de *Tipos de investimento*.
   - Cadastre um lote de R$ 10.000 à vista, depois lance uma despesa de R$ 4.000 com
     **Patrimônio = o lote**: o total investido passa a **R$ 14.000,00** e o selo 🏛️
     aparece na lista de Lançamentos.
   - Cadastre um bem **a prazo** (ex.: 4 parcelas): devem nascer 4 lançamentos pendentes
     `NOME - PARCELA i/4` em Lançamentos.
   - Defina o teto em 10%: ao ultrapassar, o cartão do bem fica destacado e o sino recebe
     *Teto do patrimônio atingido*.
   - `/patrimonio/relatorio` mostra um bem por linha, totais, grupos e o botão Imprimir;
     o painel mostra o bloco **Patrimônio — resultado dos bens**.
5. **Se o menu não aparecer ou der erro 500 em `/patrimonio`**: a 0015 não rodou. Execute o
   SQL do item 1; até lá o módulo não encontra a tabela `patrimony_assets`.
6. **Não use** `somase_instalacao_completa.sql` para atualizar banco com dados.
## Rodada 29/11/2026 — barra de cotações no topo (0014)
Dólar, euro e USDT no cabeçalho, com seta de alta/baixa, variação do dia e atualização
automática a cada 5 minutos. **Esta rodada tem migration.**
1. **Banco primeiro** (pode rodar duas vezes): envie e execute
   `database/sql/atualizar_0014_cotacoes_ticker.sql` no phpMyAdmin, ou abra
   `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0014 pelo
   `Schema::boot()`. A conferência final deve mostrar `colunas_0014 = 4`.
2. **Arquivos novos**:
   - `database/migrations/0014_exchange_rate_trend.sql`
   - `database/sql/atualizar_0014_cotacoes_ticker.sql`
   - `database/postgresql/0014_exchange_rate_trend.pg.sql`
3. **Arquivos alterados principais**: `app/Services/QuoteService.php` (ticker + variação),
   `app/Controllers/QuoteController.php` (`ticker()`), `routes/web.php` (`/api/ticker`),
   `app/Core/Schema.php` (0014), `public/_atualizar.php` (0014),
   `app/Views/layout/app_header.php` (barra), `public/assets/js/app.js` (`initFxTicker`),
   `public/assets/css/panel.css` e `app.css`, `docs/MANUAL.md`, `README.md`.
4. **Conferência depois do deploy**: abrir qualquer tela e ver a barra à direita do título
   com três cápsulas (▲ verde, ▼ vermelho ou • cinza); passar o mouse mostra o nome da
   moeda e a variação; recarregar depois de 5 minutos deve mudar o horário
   "atualizado HH:MM". No celular a barra aparece na segunda linha do cabeçalho.
5. **Se a barra aparecer sem seta** (`•` em todas): a 0014 ainda não rodou. Execute o SQL
   acima; a cotação continua sendo gravada no formato antigo até lá (há fallback e log em
   `storage/logs`).
6. **Não use** `somase_instalacao_completa.sql` para atualizar banco com dados.
## Rodada 29/11/2026 — hierarquia das contas nos filtros (sem migration)
Correção de leitura: o filtro **Todas as contas** de `/lancamentos` passa a mostrar a
conta principal seguida das modalidades. **Nenhuma alteração de banco** — o schema
continua em **0013**, então não é preciso rodar SQL nem `_atualizar.php`.
1. **Arquivos alterados** (substituir):
   - `app/Models/Account.php` (`forUser()` hierárquico + `findSibling()`)
   - `app/Controllers/AccountController.php` (guarda `garantirModalidadeUnica()`)
   - `app/Views/transactions/index.php`, `app/Views/transactions/form.php`,
     `app/Views/transactions/import.php`
   - `docs/MANUAL.md`, `README.md`, `DEPLOY_HOSTGATOR.md`
   - `tests/FeaturesTest.php` (359 verificações), `tests/SmokeTest.php`
2. **Conferência depois do deploy**:
   - `/lancamentos` → seletor **Todas as contas**: cada conta principal aparece com as
     modalidades logo abaixo, prefixadas por **↳** e com o tipo (`· Investimento`,
     `· Cartão de crédito`).
   - `/lancamentos/novo`, `/transferencias/nova`, `/lancamentos/importar`, `/relatorios`
     e `/investimentos/nova` devem mostrar a mesma ordem.
   - `/contas/nova` → tentar cadastrar uma modalidade com o mesmo nome e tipo de uma
     existente: aparece o aviso *"Já existe uma modalidade … Edite a existente"*.
3. **Modalidade que ainda aparece solta**: foi cadastrada antes desta organização (com
   `parent_id` vazio). Abra **Contas → Editar** na modalidade, escolha a conta principal
   em **Faz parte de outra conta?** e salve. A lista se reorganiza na hora.
4. **Nada a fazer no banco**: não há migration, seed nem SQL avulso nesta rodada; o
   `tools/build_sql.py` continua gerando o pacote único da versão 0013.
## Rodada 29/11/2026 — notificações, painel do usuário e 2FA (0013)

1. **Banco primeiro** (pode rodar duas vezes): envie e execute
   `database/sql/atualizar_0013_notificacoes_2fa.sql` no phpMyAdmin, ou simplesmente
   abra `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0013 pelo
   `Schema::boot()`. A conferência final deve mostrar `colunas_users = 4` e
   `tabelas_0013 = 2`.
2. **Arquivos novos**:
   - `app/Support/Totp.php`
   - `app/Models/Notification.php`, `app/Models/NotificationSetting.php`
   - `app/Services/NotificationService.php`
   - `app/Controllers/ProfileController.php`, `app/Controllers/NotificationController.php`
   - `app/Views/profile/index.php`, `app/Views/notifications/index.php`,
     `app/Views/auth/two_factor.php`
   - `public/assets/css/panel.css`
   - `database/migrations/0013_notifications_profile_2fa.sql`
3. **Arquivos alterados principais**: `routes/web.php` (rotas de perfil, notificações,
   `/api/notificacoes` e `/login/2fa`), `app/Core/Schema.php`, `public/_atualizar.php`,
   `app/Controllers/AuthController.php` (segundo fator no login),
   `app/Views/layout/app_header.php` (sino e menu do usuário no topo),
   `app/Views/layout/auth_header.php`, `app/Views/layout/site_header.php`,
   `public/assets/js/app.js` (`initTopbarPanels`), `docs/MANUAL.md`.
4. **Extensões necessárias**: nenhuma nova. O TOTP é gerado em PHP puro e o QR code usa
   a imagem pública do `api.qrserver.com`; se o servidor bloquear saída HTTP, a chave em
   texto continua funcionando no aplicativo autenticador.
5. **Conferência rápida depois do deploy**: abrir o painel e ver o sino e o chip do
   usuário ao lado de **Novo** (a barra lateral não mostra mais o bloco de usuário);
   abrir `/perfil`, salvar as preferências de notificação e clicar em **Enviar aviso de
   teste**; ativar o 2FA, sair e entrar digitando o código de 6 dígitos; conferir
   `/notificacoes` e `GET /api/notificacoes`.
6. **Atenção**: quem ativar o 2FA passa a depender do aplicativo autenticador. Se perder
   o celular, o administrador pode desativar em `/admin/usuarios` (ou direto no banco:
   `UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL,
   two_factor_confirmed_at = NULL WHERE id = X;`).
7. **Não use** `somase_instalacao_completa.sql` para atualizar banco com dados.

## Rodada 29/11/2026 — moeda, corretoras e cotação (0012)

1. **Banco primeiro** (pode rodar duas vezes): envie e execute
   `database/sql/atualizar_0012_moedas_corretoras.sql` no phpMyAdmin, ou simplesmente
   abra `https://finance.minasbyte.com/_atualizar.php?sql=1`, que aplica a 0012 pelo
   `Schema::boot()`. A conferência final deve mostrar `colunas_0012 = 14` e
   `tabelas_0012 = 2`.
2. **Arquivos novos** (além dos alterados):
   - `app/Support/HttpClient.php`
   - `app/Models/Currency.php`, `app/Models/Broker.php`
   - `app/Services/QuoteService.php`, `app/Services/MarketCatalogService.php`
   - `app/Controllers/QuoteController.php`
   - `public/assets/css/currency.css`
3. **Arquivos alterados principais**: `routes/web.php`, `app/Core/Schema.php`,
   `public/_atualizar.php`, `app/Models/Account.php`, `app/Models/Investment.php`,
   `app/Services/InvestmentService.php`, `app/Controllers/AccountController.php`,
   `app/Controllers/InvestmentController.php`, `app/Views/accounts/form.php`,
   `app/Views/accounts/index.php`, `app/Views/investments/form.php`,
   `app/Views/investments/index.php`, `app/Views/investments/return.php`,
   `app/Views/layout/app_header.php`, `app/Views/layout/auth_header.php`,
   `app/Views/layout/site_header.php`, `public/assets/js/app.js`.
4. **Extensões necessárias**: `curl` (recomendado) e `openssl` para as APIs de cotação.
   Sem `curl` o `HttpClient` cai para `file_get_contents` e, se a hospedagem bloquear
   saída HTTP, a tela continua funcionando com a última cotação gravada.
5. **Conferência rápida depois do deploy**: abrir `/contas` e ver a barra "Atualizar
   cotação" com a data da coleta; criar uma conta de investimento em dólar com corretora
   Nomad e conferir o selo "Exterior"; abrir `/investimentos` e ver a coluna "Valor de
   hoje". O endpoint `GET /api/cotacoes` deve responder JSON com dólar, euro e cripto.
6. **Não use** `somase_instalacao_completa.sql` para atualizar banco com dados.

## Rodada 27/11/2026 — documentos, imóveis e lote

1. **Banco primeiro**: importe `database/migrations/0006_documents_properties.sql` no phpMyAdmin (banco `inlaud99_appfinance`). Pode rodar duas vezes: a segunda não faz nada.
2. Envie os arquivos alterados (veja a lista no relatório da rodada), incluindo `app/Services/Documents/`, `app/Controllers/DocumentController.php`, `app/Controllers/ImportController.php`, as views novas e `public/assets/js/documents.js` e `import.js`.
3. Crie `storage/uploads` com permissão **775** (fora de `public_html`, como `storage/logs`).
4. Confira no `.env`: `ATTACHMENT_MAX_MB=10`; opcionalmente `OCR_SPACE_API_KEY` e `OCR_SPACE_ENGINE=2`.
5. Teste: abrir `/lancamentos/novo`, colar um código de boleto e conferir valor/vencimento; importar um OFX pequeno; abrir um anexo e confirmar que **sem login** a rota redireciona para `/login`.
## Rodada 28/11/2026 — CEP, dashboard, formas de pagamento e investimentos
1. **Banco primeiro**: importe `database/migrations/0007_cep_payments_investments.sql` no phpMyAdmin (banco `inlaud99_appfinance`). É idempotente: rodar duas vezes não gera erro nem duplica os catálogos (usa `INSERT ... SELECT ... FROM DUAL WHERE NOT EXISTS`). Alternativa: use `database/sql/somase_atualizar_banco.sql`, já com a 0007 incluída.
2. Envie os arquivos alterados: `app/Models/{PaymentMethod,InvestmentType,CostCenter,Account,Investment}.php`, `app/Services/{CepService,InvestmentProjection,InvestmentService,FinanceService,Slug}.php`, `app/Controllers/{CepController,PaymentMethodController,InvestmentTypeController,CatalogController,AccountController,InvestmentController,TransactionController}.php`, as views novas/alteradas (`catalog/payment_methods.php`, `investments/*.php`, `catalog/cost_centers.php`, `transactions/*.php`, `accounts/form.php`, `layout/app_header.php`), `public/assets/js/cep.js`, `public/assets/css/app.css` e `routes/web.php`.
3. Crie `storage/cache/cep` com permissão **775** (fora de `public_html`, igual a `storage/logs`). Sem escrita, a busca de CEP continua funcionando, só não guarda cache.
4. Não há variável de ambiente nova obrigatória. A ordem dos provedores de CEP é fixa (ViaCEP → BrasilAPI → OpenCEP) e não exige chave. As taxas de referência (CDI/Selic 10,65% a.a., IPCA 4,50% a.a.) ficam em `app/Models/InvestmentType.php` (`REFERENCE_RATES`) para ajuste manual quando o Copom mudar.
5. Teste em produção, nesta ordem: `/centros-custo` (digitar `01310-100` e conferir rua/bairro/cidade/UF); `/lancamentos` (deve abrir com o chip "Mostrando apenas débitos de…" e cinco cartões); `/lancamentos/novo` (digitar minúsculas e conferir que grava em MAIÚSCULA, e ver "DÉBITO EM CONTA" na lista); `/formas-pagamento`; `/investimentos/tipos`; `/investimentos` (botão "Lançar estimado").
6. Se o sistema mostrar 503 "Banco de dados precisa ser atualizado", a 0007 ainda não foi importada — importe e recarregue. Nada é perdido: a migration só adiciona colunas/tabelas e semeia catálogos.
## Rodada 28/11/2026 (2) — cartão de crédito e memória da importação
1. **Banco primeiro**: importe `database/migrations/0009_credit_cards.sql` no phpMyAdmin (banco `inlaud99_appfinance`). É idempotente: rodar duas vezes não gera erro. Alternativa: `/_atualizar.php` ou `database/sql/somase_atualizar_banco.sql`.
2. Envie os arquivos alterados: `app/Models/{Account,ImportRule}.php`, `app/Controllers/{AccountController,ImportController}.php`, `app/Core/{Schema,Flash}.php`, `app/Views/accounts/{form,index}.php`, `app/Views/transactions/{form,import}.php`, `public/_atualizar.php`, `public/assets/js/{app,import}.js` e `public/assets/css/app.css`.
3. Teste, nesta ordem: `/contas` → **+ Modalidade → Cartão de crédito** (informe limite, final, bandeira e vencimento da fatura); abra `/lancamentos/novo` e confira o cartão no seletor de conta (a forma de pagamento já vem "Cartão de crédito"); em `/lancamentos/importar` escolha o cartão, importe a fatura, ajuste categoria/centro de custo e importe outra vez o mesmo extrato com datas novas: as linhas devem vir com o selo **Aprendido**.
4. O cartão não soma no "saldo em contas" do painel nem no total consolidado da conta principal — o saldo dele é a fatura (dívida).

## Rodada 28/11/2026 (3) — o banco se atualiza sozinho
1. Envie os arquivos (`app/Core/{Schema,Migrator,ErrorHandler}.php`, `app/Middlewares/AdminMiddleware.php`, `public/index.php`, `public/_atualizar.php`, `.env.example`). Não é mais obrigatório importar SQL antes: ao abrir qualquer página, o sistema compara a versão do código (`0009`) com o banco e aplica o que falta, gravando o resultado em `storage/cache/schema.json`.
2. Se preferir controlar na mão, importe `database/sql/atualizar_0009_cartao.sql` (arquivo único, idempotente) ou `database/migrations/0009_credit_cards.sql` no phpMyAdmin antes de enviar os arquivos.
3. Confira em `/_atualizar.php` o bloco **Atualização automática**: deve estar "ligada" e mostrar a última tentativa com os arquivos aplicados.
4. Para desligar a automação: `AUTO_MIGRATE=false` no `.env`. O sistema volta a mostrar o 503 pedindo a migration manual.
5. A pasta `storage/cache` precisa ter permissão de escrita (775), como `storage/logs`.

## Rodada 28/11/2026 (4) — fatura do cartão (pagamento total, parcial e rateio)
1. **Banco**: o sistema aplica sozinho ao abrir a primeira página (a versão do código passou a ser `0010`). Se preferir controlar na mão, importe `database/sql/atualizar_0010_fatura_cartao.sql` no phpMyAdmin (banco `inlaud99_appfinance`) — ele cria as três tabelas do pagamento, o índice `idx_transactions_card_invoice` e **corrige as compras de cartão que foram importadas como "Paga"** (voltam para "Pendente"). É idempotente e pode rodar duas vezes.
2. Envie os arquivos: `app/Models/{CardInvoice,Account,Transaction}.php`, `app/Controllers/{CardInvoiceController,ImportController,TransactionController}.php`, `app/Core/Schema.php`, `app/Views/transactions/{card_invoice,index}.php`, `routes/web.php`, `public/_atualizar.php`, `public/assets/js/{card-invoice,app}.js`, `public/assets/css/app.css`, `database/migrations/0010_card_invoice_payments.sql`.
3. Teste em `/lancamentos`: as compras do cartão devem estar **Pendente**, com o botão verde **Pagar fatura**. Clique nele e confira a tela da fatura (em aberto, já pago, limite e compras).
4. Faça um pagamento parcial: escolha **Outro valor (parcial)**, informe um valor e use **+ Adicionar outra conta** para dividir entre dois bancos (ex.: R$ 300,00 do Nubank + R$ 200,00 do C6). O rodapé precisa mostrar "Rateado = Falta R$ 0,00"; o botão fica bloqueado enquanto não fechar. Ao registrar, os saldos das duas contas caem, o cartão recebe a transferência e as compras mais antigas são abatidas.
5. Depois pague **a fatura toda**: a tela deve mostrar **Fatura em aberto R$ 0,00**, todas as compras como Pagas e o histórico com as contas de origem.
6. Em `/lancamentos/importar`, importe a fatura do cartão: as linhas entram **Pendentes**, com vencimento da fatura (compra depois do fechamento cai no mês seguinte) e sem data de pagamento.
7. Se aparecer 503, abra `/_atualizar.php` e clique em **Aplicar migrations pendentes** (ele lista 0004 a 0011). Nada é apagado.

## Rodada 28/11/2026 (5) — primeiros passos, manual e data digitável
1. **Banco**: a versão do código passou a ser `0011`. O sistema aplica sozinho ao abrir a primeira página. Para controlar na mão, importe `database/sql/atualizar_0011_primeiros_passos.sql` no phpMyAdmin (banco `inlaud99_appfinance`): é uma coluna só (`users.onboarding_dismissed_at`), idempotente, e termina mostrando `coluna_0011 = 1`.
2. Envie os arquivos: `app/Models/Onboarding.php`, `app/Controllers/{DashboardController,ManualController,RegisterController}.php`, `app/Support/Markdown.php`, `app/Views/dashboard/{index,onboarding}.php`, `app/Views/manual/index.php`, `app/Views/auth/{register,complete}.php`, `app/Views/layout/app_header.php`, `routes/web.php`, `public/assets/{js/app.js,css/app.css}`, `app/Core/Schema.php`, `public/_atualizar.php`, **`docs/MANUAL.md`** e **`AGENTS.md`**.
3. Teste o cadastro em `/cadastro`: no campo **Data de nascimento** digite só os números (`05031990`). As barras devem aparecer sozinhas e o cadastro deve concluir normalmente.
4. Entre com um usuário **sem conta**: o painel mostra o bloco **Primeiros passos** (conta → categorias → lançamento). Clique em **Já sei, esconder** e recarregue: não deve voltar.
5. Abra **Manual** no menu (abaixo de Suporte técnico), confira o índice, os links internos e o botão **Imprimir / salvar PDF**. O botão **Rever primeiros passos** traz o bloco de volta ao painel.
6. O manual não precisa de banco, mas `docs/MANUAL.md` **precisa** subir junto com os arquivos — sem ele a página `/manual` mostra o aviso de manual indisponível.
7. Se aparecer 503, abra `/_atualizar.php` e clique em **Aplicar migrations pendentes** (agora lista 0004 a 0011). Nada é apagado.

## Se a tela mostrar 503 "Banco de dados inconsistente"
1. Isso significa que o código novo está no ar e falta uma migration (ex.: `payment_methods` da 0007). Nenhum dado foi apagado por isso.
2. Normalmente o próprio sistema resolve: a primeira página aberta aplica as migrations pendentes e recarrega. Se o 503 insistir, abra `/_atualizar.php` logado como administrador e clique em **Aplicar migrations pendentes** (ou baixe o SQL pendente e importe no phpMyAdmin). Ele detecta 0004 a 0011 e executa só o que falta.
3. Confira a seção **Seus dados**. Se contas e lançamentos estiverem zerados, o banco foi recriado (uso indevido de `somase_instalacao_completa.sql`): restaure o backup do cPanel antes de continuar.
4. Enquanto a migration não for aplicada, o sistema segue no ar com o aviso "Banco desatualizado" no topo e as formas de pagamento antigas.
## Arquivo único do MySQL (recomendado)
`database/sql/somase_mysql_unico.sql` serve para banco novo **e** para banco com dados. Ele não tem `DROP`, `TRUNCATE` nem `DELETE`: cria as tabelas que faltarem, aplica as migrations 0004 a 0011, carrega perfis, permissões, bancos, categorias e centros padrão, e só cria o `admin@example.com` se ele ainda não existir. Pode ser importado quantas vezes quiser.
1. No phpMyAdmin, selecione o banco `inlaud99_appfinance`.
2. Aba **Importar** → escolha `somase_mysql_unico.sql` → **Executar**.
3. Confira o resultado das consultas finais: 27 tabelas, 9 formas de pagamento, 14 tipos de investimento e a contagem dos seus lançamentos.
4. Se o phpMyAdmin recusar por tamanho, use `somase_atualizar_banco.sql` (menor e também idempotente) ou o `/_atualizar.php`.
