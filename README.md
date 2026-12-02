# APPFINANCE

Sistema financeiro pessoal e empresarial simples, responsivo e mobile-first, construído em PHP 8.x, MySQL/MariaDB, HTML5, CSS3 e JavaScript, com foco em hospedagem compartilhada Apache/HostGator. A aplicação mantém o framework MVC próprio herdado do projeto-base e evolui sua estrutura sem dependências que exijam Node.js ou processos permanentes no servidor.

> **Banco de dados — regra obrigatória:** o projeto mantém duas versões do SQL. Toda alteração em `database/migrations/*.sql` ou `database/seeds/*.sql` (MySQL, usado em produção) deve ser replicada em `database/postgresql/` **no mesmo commit**, rodando `python3 tools/build_postgres_sql.py && python3 tools/build_postgres_sql.py --validar && python3 tools/check_sql_parity.py`. O verificador falha quando a pasta PostgreSQL fica atrasada. Detalhes em [database/postgresql/README.md](database/postgresql/README.md).

> **Estado da configuração de produção:** o projeto não está conectado ao banco de produção. As credenciais reais da HostGator deverão ser informadas somente após a validação da estrutura, das migrations e dos testes locais.

## Diagnóstico técnico inicial

A auditoria foi realizada antes da implementação da evolução solicitada. O projeto atual é um esqueleto MVC em PHP puro, com autoload PSR-4 manual, roteador próprio, PDO para MySQL/MariaDB, autenticação por sessão, RBAC orientado a banco, suporte opcional a multi-tenant, CSRF, auditoria e um endpoint específico de consulta de CNPJ.

| Área auditada | Situação encontrada | Impacto para a evolução |
|---|---|---|
| Linguagem | PHP 8.1 ou superior, com HTML, CSS e JavaScript | Compatível com PHP 8.x da HostGator |
| Framework | Nenhum framework de terceiros; MVC e Router próprios | Preservar a base reduz dependências e simplifica o deploy |
| Banco | PDO com MySQL/MariaDB, prepared statements e `utf8mb4` | Adicionar migrations versionadas e índices financeiros |
| Tabelas | `roles`, `permissions`, `role_permissions`, `users`, `tenants`, `user_tenants`, `audit_logs`, `cnpj_cache` e `cnpj_rate_limit` | Não havia tabelas de contas, lançamentos, recorrências ou investimentos |
| Autenticação | Login/logout por sessão, `password_hash`/`password_verify`, role e permissões | Reaproveitar e reforçar isolamento por `user_id` |
| Rotas | Login, seleção de empresa, dashboard, usuários e CNPJ | Criar rotas autenticadas para dashboard, lançamentos, contas, investimentos, cadastros e relatórios |
| Dashboard | Placeholder com contagem de usuários | Substituir por indicadores financeiros agregados |
| Interface | Bootstrap via CDN, sidebar fixa e CSS mínimo | Adotar layout mobile-first, navegação adaptativa e lançamento rápido |
| APIs | `GET /api/cnpj/{cnpj}` com fallback, cache, rate-limit e auditoria | Preservar o endpoint e adicionar APIs financeiras em PHP |
| Instalação | `_instalar.php` executava somente a migration principal e o seed administrativo | Atualizar o instalador para executar todas as migrations/seed versionados |
| Deploy | `.htaccess`, document root em `public/` e armazenamento de sessão em `storage/` | Manter o modelo compatível com Apache compartilhado |

### Funcionalidades preservadas

A evolução preserva o autoload manual, a conexão PDO, o roteador com grupos e middlewares, a autenticação existente, o RBAC, o suporte opcional a tenants, o registro de auditoria, a consulta de CNPJ e os scripts de diagnóstico e instalação. O CRUD de usuários continua disponível para perfis com a permissão `manage_users`.

### Problemas encontrados

O projeto inicial não possuía domínio financeiro implementado: não havia contas, categorias, centros de custo, lançamentos, recorrências, investimentos, rendimentos, transferências, relatórios ou regras de atualização de saldo. O dashboard era apenas uma tela demonstrativa, a navegação apresentava somente duas áreas e o CSS não contemplava os requisitos mobile-first, PWA, gráficos, filtros e cards responsivos.

Também foi identificado que o instalador não executava automaticamente a migration de CNPJ, que não existia uma camada de serviço financeiro, que não havia paginação ou consultas agregadas do domínio, e que o isolamento de dados financeiros por usuário ainda precisava ser aplicado em todas as queries novas. A conexão com produção permanece intencionalmente pendente.

## Arquitetura implementada

A arquitetura evoluída mantém o MVC simples e acrescenta uma camada de domínio compatível com hospedagem compartilhada. A implementação atual inclui:

```text
public/
  index.php                 Front controller
  assets/css/app.css        Design system mobile-first
  assets/js/app.js          Interações globais, gráficos e navegação
  assets/js/cnpj-lookup.js  Módulo CNPJ preservado
  manifest.json             Metadados PWA
  sw.js                     Service worker sem backend permanente
app/
  Controllers/              Entrada HTTP, validação e resposta
  Core/                     Router, PDO, Auth, View, CSRF e auditoria
  Models/                   Entidades e consultas orientadas a PDO
  Services/                 Regras de saldo, recorrência e investimentos
  Views/                    Layouts, dashboard e telas de domínio
config/                     Configurações sem credenciais
routes/                     Rotas HTML e API
 database/
  migrations/               SQL versionado e idempotente
  seeds/                    Dados demonstrativos não reais
storage/                    Logs, sessões e uploads fora do público
```

As entidades financeiras implementadas contêm `user_id`, utilizam prepared statements, validam identificadores recebidos e aplicam o escopo do usuário nas consultas. O saldo disponível é calculado com base em saldo inicial e movimentações efetivadas: despesas pendentes não reduzem o saldo, receitas previstas não aumentam o saldo e transferências entre contas não entram como receita ou despesa.

## Escopo funcional da evolução

A aplicação tem uma tela única de **Novo Lançamento** para receitas e despesas, com recorrência opcional e campos avançados recolhíveis. Também conta com contas financeiras, categorias, centros de custo, lançamentos com status e filtros, recorrências sem duplicidade, investimentos, aplicações, resgates, rendimentos manuais, rankings baseados exclusivamente nos dados cadastrados pelo usuário, fluxo de caixa, relatórios e exportação CSV. A ação **Imprimir / PDF** usa o diálogo de impressão do navegador, compatível com hospedagem compartilhada e sem biblioteca externa obrigatória.

O dashboard apresenta saldo total, receitas, despesas, resultado do mês, total investido, rendimentos, evolução mensal em canvas, composição de despesas, maiores receitas, próximos vencimentos, alerta de pendências e comparação de rentabilidade absoluta e percentual. Nenhuma afirmação sobre bancos externos será feita sem fonte ou integração externa autorizada.

## Banco de dados e migrations

A migration base existente continua sendo a origem das tabelas de autenticação, RBAC, multi-tenant e auditoria. As migrations financeiras estão em `0003_finance_schema.sql`, com chaves estrangeiras e índices para `user_id`, `account_id`, `category_id`, `cost_center_id`, `transaction_date`, `due_date` e `status`. O seed financeiro `0002_finance_seed.sql` é idempotente e contém somente categorias e centros de custo demonstrativos.

As credenciais da produção não são armazenadas no GitHub. Para instalação, copie `.env.example` para `.env`, preencha apenas o ambiente escolhido e execute o instalador protegido ou os arquivos SQL pelo phpMyAdmin. O arquivo `.env` está ignorado pelo Git.

## Segurança

O sistema utiliza `password_hash`, `password_verify`, prepared statements com emulação desativada, escape de saída HTML, token CSRF em formulários de escrita, cookies de sessão `HttpOnly`/`SameSite`, headers básicos de segurança, auditoria e autorização por usuário. Toda query financeira deverá filtrar pelo usuário autenticado e toda operação de escrita relevante deverá registrar auditoria.

## Acesso: login, cadastro e painel administrativo

O login aceita e-mail/senha e, opcionalmente, Google e Microsoft. O bloqueio por tentativas usa `LOGIN_MAX_ATTEMPTS`/`LOGIN_LOCK_MINUTES`, a sessão é regenerada no login e contas inativas são recusadas com aviso. Não há envio de e-mails: a recuperação de senha orienta falar com o administrador, e a senha temporária gerada no painel é exibida uma única vez.

O cadastro valida nome completo, e-mail único, data de nascimento real (idade mínima em `REGISTRATION_MIN_AGE`), senha forte, confirmação e aceite dos termos, com honeypot e limite de `REGISTRATION_MAX_PER_HOUR` cadastros por IP. Os textos de `/termos` e `/privacidade` são modelos marcados como rascunho e precisam de revisão jurídica antes da publicação.

O painel em `/admin` exige superadministrador ou a permissão `access_admin_panel` e oferece visão geral, busca e filtros de usuários, exportação CSV, edição de nome/perfil/status, ativação/desativação, redefinição de senha e auditoria. A rota antiga `/usuarios` redireciona para `/admin/usuarios`.

Os botões Google e Microsoft ficam sempre visíveis. Enquanto as credenciais não forem preenchidas, eles aparecem com o selo **"em ativação"** e o clique volta ao login explicando o que falta. Para ativar, siga [`docs/OAUTH_SETUP.md`](./docs/OAUTH_SETUP.md) e preencha `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET` e `MICROSOFT_CLIENT_ID`/`MICROSOFT_CLIENT_SECRET`/`MICROSOFT_TENANT` no `.env`.

Se o código for atualizado antes do banco, o sistema mostra a página "Banco de dados precisa ser atualizado" (503) em vez de erro 500. Abra `/_atualizar.php` (logado como administrador ou com o `APP_SECRET`) para aplicar a migration pendente, ver o estado do ambiente e os últimos erros do log.

## Logs e diagnóstico de erros

Todo erro da aplicação é registrado em `storage/logs/`, em arquivos diários:

| Arquivo | Conteúdo |
| --- | --- |
| `app-AAAA-MM-DD.log` | tudo (DEBUG, INFO, WARNING, ERROR), com contexto de cada requisição |
| `erros-AAAA-MM-DD.log` | somente ERROR/CRITICAL, já com a pilha resumida |
| `php_errors.log` | erros nativos do PHP (`error_log` do php.ini) |

Cada linha traz data/hora, nível e um **código de requisição de 8 caracteres** (`request_id`), além de método, rota, IP e usuário. O mesmo código aparece na tela de erro 500 ("Código do erro: A15D5388"), então dá para achar a falha exata no log sem adivinhar. Senhas, tokens CSRF e cookies são mascarados (`***`) antes de gravar.

O tratamento é centralizado em `app/Core/ErrorHandler.php`: ele captura exceções, warnings e erros fatais e escolhe a página correta — **503 "Banco de dados precisa ser atualizado"** quando falta a migration 0004, **503 "Banco de dados indisponível"** quando a conexão falha e **500 com código de referência** nos demais casos. O front controller (`public/index.php`) também roda dentro de `try/catch`, então nada escapa sem log.

Para ler os logs no servidor (sem SSH), abra `/_logs.php` logado como administrador ou informe o `APP_SECRET`:

- lista os arquivos, com tamanho e data;
- mostra as últimas 100/300/1.000/5.000 linhas, com filtro por texto (código do erro, e-mail, rota) e por nível (erros/avisos);
- permite baixar o arquivo bruto e apagar logs com mais de 30 dias;
- avisa quando `storage/logs` está sem permissão de escrita.

### "Cadastrei e não apareceu": suporte técnico do usuário

Quando um cadastro não aparece na tela, o caminho mais rápido é `/_suporte.php` (link **Suporte técnico** no rodapé do menu). A página é liberada para qualquer usuário logado e mostra:

- identificação da sessão (id, nome, e-mail, perfil) e o `request_id` atual;
- migrations pendentes (`Schema::pending()`) e o que exatamente falta;
- quantas contas, lançamentos, centros de custo e investimentos existem **para aquele usuário**;
- o botão **Testar gravação no banco**, que roda quatro passos dentro de uma transação com `rollback` (nada fica gravado): leitura de contas, insert com as colunas antigas, insert com as colunas da migration 0007 e leitura de `payment_methods`/`investment_types`. O resultado mostra `ok` ou a mensagem SQL completa (ex.: `SQLSTATE[42S22] ... Unknown column 'investment_rate'`);
- os últimos 15 erros/avisos do log, já sem o ruído de testes automatizados;
- um bloco **Diagnóstico para copiar**, para colar no atendimento.

Cada teste gera um **código de 8 caracteres** exibido na tela e gravado no log (`suporte.teste_gravacao.ok` ou `suporte.teste_gravacao.falhou`). Os cadastros também ganharam código próprio: `conta.cadastro`, `lancamento.cadastro`, `centro_custo.cadastro`, `categoria.cadastro`, `investimento.cadastro`, `forma_pagamento.cadastro` e `tipo_investimento.cadastro`, sempre com as etapas `.inicio`, `.ok` (com o id criado e a contagem do usuário) e `.falhou` (com a exceção, o SQLSTATE e o payload mascarado). Basta procurar o código em `/_logs.php`.

Se o teste falhar no passo "Gravação completa (com campos de investimento)" com `Unknown column`, a migration 0007 não foi aplicada: abra `/_atualizar.php` ou importe `database/sql/somase_mysql_unico.sql`. Se todos os passos passarem mas a tela continuar vazia, o problema está na listagem — compare o total mostrado em `conta.listagem` no log com o que a tela exibe.

**Sessão de um banco anterior (erro 1452).** Quando o banco é reimportado e os IDs dos usuários mudam, o navegador pode continuar com um cookie de sessão que aponta para um `user_id` inexistente. O MySQL recusa a gravação com `Integrity constraint violation: 1452 ... fk_accounts_user`, a tela mostra zero contas e o cadastro falha. O sistema agora confere o `user_id` da sessão em `users` a cada página autenticada (`Auth::ensureValidSession()`), encerra a sessão órfã e leva ao login com o aviso “Sua sessão era de um banco anterior...”. O evento fica no log como `auth.sessao_orfa`. A tela `/_suporte.php` mostra a linha **Usuário no banco** e, nesse caso, o link **Sair e entrar novamente**. Para conferir os usuários existentes e as linhas órfãs, rode `database/sql/diagnostico_usuarios.sql` (somente leitura) no phpMyAdmin.

Se `storage/logs` não for gravável, o Logger tenta criá-la com 0755 e, em último caso, grava no diretório temporário do PHP — a aplicação nunca quebra por causa do log.

## Desenvolvimento local

1. Copie `.env.example` para `.env` e configure um banco MySQL/MariaDB local.
2. Execute `database/migrations/*.sql` e `database/seeds/*.sql` em ordem, ou use `public/_instalar.php` protegido.
3. Aponte o document root do Apache para `public/` ou utilize o `.htaccess` da raiz em um ambiente compatível.
4. Para PHP embutido em desenvolvimento, execute `php -S 127.0.0.1:8000 -t public tools/router.php`.
5. Execute `php tests/SmokeTest.php` com o banco local preparado.
6. Acesse `/login` e altere imediatamente a senha do usuário administrativo inicial quando o seed for utilizado.

## HostGator/cPanel

Consulte [`DEPLOY_HOSTGATOR.md`](./DEPLOY_HOSTGATOR.md) para upload, configuração do document root, criação do banco, permissões de `storage/`, versão do PHP, HTTPS e limpeza dos scripts de instalação/diagnóstico após o uso. O sistema foi desenhado para funcionar sem Docker, Redis, workers ou servidor Node permanente.

### CONFIGURAÇÃO DO BANCO DE PRODUÇÃO PENDENTE

A configuração real do banco da HostGator ainda não foi conectada. Quando as migrations, a interface e os testes estiverem validados, o sistema estará pronto para receber as credenciais de produção.

## Qualidade e testes

A validação executada inclui lint de todos os PHP, checagem de sintaxe JavaScript e JSON, reinstalação do banco local do zero e repetida, smoke test de saldo, receita, despesa pendente, transferência, recorrência, aplicação, rendimento, resgate e agregações do dashboard, teste HTTP das rotas autenticadas, exportação CSV, assets PWA, inspeção visual do login/dashboard/lançamento e rejeição de POST sem CSRF. Também foi verificado que uma transferência entre contas não é contabilizada como receita ou despesa.

## Repositório original

O repositório `ASOARESBH/phppadrao` foi usado apenas como origem da base. O desenvolvimento ocorre de forma independente neste repositório `APPFINANCE`; o projeto original não deve ser alterado.

### Arquivos SQL prontos para importar (`database/sql/`)
| Arquivo | Quando usar | O que faz |
| --- | --- | --- |
| **`somase_mysql_unico.sql`** | **qualquer banco (recomendado)** | **arquivo único: cria as tabelas que faltarem, aplica as migrations 0004 a 0009, carrega perfis, permissões, 464 bancos, 17 categorias e 5 centros padrão, cria `payment_methods`/`investment_types` e o `admin@example.com`. Não tem `DROP`, `TRUNCATE` nem `DELETE`: pode ser importado em banco vazio ou em produção com dados, quantas vezes quiser.** |
| `somase_instalacao_completa.sql` | banco novo ou vazio | cria as 20 tabelas (já com a `0004`), carrega perfis, permissões, categorias e centros de custo padrão e cria `admin@example.com` / `Admin@123`. **Apaga as tabelas existentes.** |
| `somase_atualizar_banco.sql` | banco que já tem dados (produção) | não apaga nada: consulta o `information_schema` e cria apenas o que falta nas migrations 0004 a 0009. Idempotente, roda em MySQL 5.7+/8 e MariaDB 10.3+ sem procedures. |
| `somase_completo_com_demo.sql` | homologação e testes | dump completo do banco de desenvolvimento (4 usuários de teste, 2 contas, 101 lançamentos, investimentos e logs). **Não usar em produção.** |

Todos terminam com consultas `SELECT` de verificação, então o phpMyAdmin mostra na tela o resultado da importação. Os arquivos são gerados por `tools/build_sql.py` a partir do banco local.

**Na dúvida, use `somase_mysql_unico.sql`.** Ele substitui os dois primeiros: em banco vazio instala tudo; em banco com dados apenas completa o que falta, sem tocar nos registros existentes. Testado em banco vazio, em banco com dados e em banco sem a migration 0007 — nas três situações terminou com 23 tabelas, 9 formas de pagamento e 14 tipos de investimento.

## Leitura de documentos, imóveis e lançamento em lote (27/11/2026)

Esta rodada adiciona três frentes que conversam entre si:

### 1. Ler boleto, conta ou cupom em `/lancamentos/novo`
- O card **Ler boleto, conta ou cupom** aceita PDF, foto (inclusive câmera do celular) ou o código digitado.
- O OCR roda **no navegador** e é **servido pelo próprio site** (sem CDN de modelos): `pdf.js 3.11.174` (texto do PDF e render da 1ª página), `zxing-wasm 3.1.8` (QR Code, ITF do boleto e linha digitável) e **PaddleOCR PP-OCRv6 tiny** via `onnxruntime-web 1.23.2` (texto da imagem, com caixa e confiança por linha). Tudo fica em `public/assets/ocr/v6-tiny/` (modelos `.ort`, dicionário, `ort-wasm-simd-threaded.wasm`, `zxing_reader.wasm`, `pdf.min.js`) e o bundle `somase-leitor.js` expõe `window.SomaseLeitor`. O `tesseract.js` saiu do caminho principal: só carrega como reserva se o PaddleOCR falhar.
- Os modelos são **pré-carregados** quando o cartão do leitor aparece (barra de progresso) e o tempo da primeira leitura fica em `localStorage`; acima de 12 s aparece o aviso de aparelho lento, sem trocar de motor. O `public/.htaccess` declara os MIME `wasm`/`ort` e cache de um ano.
- O navegador envia as **linhas do OCR** (`lines`, com texto, caixa e confiança) no `POST /lancamentos/ler-documento`, junto do código lido; a resposta traz também `ocr_confidence` e `ocr_lines`.
- O texto/código é interpretado no servidor por `POST /lancamentos/ler-documento` (JSON), que devolve a sugestão de lançamento: valor, vencimento, beneficiário, CNPJ, categoria, imóvel, código e avisos.
- Regras implementadas em `app/Services/Documents/`:
  - **Boleto bancário**: linha de 47 dígitos (mód. 10 por campo + mód. 11 geral) ou código de barras de 44; valor e fator de vencimento saem do código. Fator reiniciado em 1000 no dia 22/02/2025 (FEBRABAN) — a data escolhida é a mais próxima de hoje.
  - **Arrecadação/convênio** (água, luz, gás, telefone, IPTU): linha de 48 dígitos começando com 8 (DVs por bloco) ou 44 sem DVs; valor nas posições 5–15 e segmento (1 a 7) identificado.
  - **NFC-e/NF-e**: chave de 44 dígitos (modelo 55/65), CNPJ do emitente e nº da nota; valor total vem do texto do cupom.
  - **Imóvel**: o número de instalação/medidor cadastrado em `cost_centers.identifiers` é procurado no texto; se o usuário tem um único imóvel, ele já vem selecionado.
  - **Duplicidade**: se o `document_code` já existe para o usuário, a resposta traz `duplicate: true` e o formulário avisa.
- Fallback opcional **OCR.space**: `POST /lancamentos/ler-documento/ocr` (multipart, até 1 MB). A chave fica no `.env` (`OCR_SPACE_API_KEY`), nunca no JavaScript.

### 2. Anexos privados
- Upload no próprio formulário (`enctype="multipart/form-data"`), validado por `finfo` (PDF/JPG/PNG/WEBP/HEIC/TIFF) e limitado por `ATTACHMENT_MAX_MB` (padrão 10 MB).
- Gravado fora de `public/`, em `storage/uploads/u{id}/AAAA/MM/{24 hex}.{ext}`.
- Entrega somente por `GET /lancamentos/{id}/anexo` (dono do lançamento), com `X-Content-Type-Options: nosniff` e `Content-Security-Policy: sandbox`; `?baixar=1` força download. Excluir o lançamento apaga o arquivo.
- O service worker ignora essa rota (nada de cache de documento privado).

### 3. Lançamento em lote em `/lancamentos/importar`
- Aceita **OFX** (SGML/XML, Windows-1252, FITID) e **CSV** (separador `;`, `,` ou tab; BOM; colunas data/descrição/valor ou débito/crédito; linhas de saldo ignoradas).
- Prévia (`POST /lancamentos/importar/extrato`) marca `imported` (FITID/hash já usado), `similar` (mesma conta, data e valor) e sugere categoria/centro de custo pelas descrições já usadas pelo usuário.
- Grade de revisão responsiva (360 px ok) com incluir/desincluir, edição de data, descrição, valor, tipo, categoria e imóvel.
- `POST /lancamentos/importar/confirmar` grava até 300 linhas, com erro por linha, `import_ref` único e auditoria (`import_preview`, `import`).

### 4. Imóveis e centros de custo (`/centros-custo`)
- `cost_centers.kind` (`property`, `vehicle`, `company`, `project`, `general`), `address` e `identifiers` (instalação/medidor/matrícula, separados por vírgula).
- Pílulas de tipo no formulário, campos de endereço/identificadores só para imóvel, cartões de imóvel com total do mês e atalho para `/lancamentos?cost_center_id=…&date_from=…&date_to=…`.
- Filtros `?tipo=property` na lista e `center_kind=property` em `/lancamentos`; a lista mostra o imóvel e o 📎 do anexo.

## CEP, dashboard, formas de pagamento e investimentos (28/11/2026)

### 1. CEP nos centros de custo (`/centros-custo`)
- O endereço passou a ser estruturado: `zip_code`, `street`, `address_number`, `complement`, `neighborhood`, `city`, `state`. O campo antigo `address` continua preenchido por `CostCenter::composeAddress()`, então relatórios e lançamentos antigos não quebram.
- Busca automática ao digitar os 8 dígitos (ou ao sair do campo) por `GET /api/cep?cep=01310-100`, com máscara, debounce e preenchimento de rua/bairro/cidade/UF.
- **Fallback em cascata**: ViaCEP → BrasilAPI → OpenCEP. A resposta informa a fonte (`{"fonte":"ViaCEP","cache":true}`) e a tela mostra "Endereço preenchido · ViaCEP". Se um provedor cair, o próximo responde; se todos falharem, o formulário segue editável (a busca nunca bloqueia o cadastro).
- Cache de 7 dias em `storage/cache/cep/` (um JSON por CEP), reduzindo latência e evitando rate-limit.

### 2. `/lancamentos` — débitos do mês e mini dashboard
- Ao abrir sem filtros, a lista mostra **somente despesas do mês corrente** (tipo `expense`, de 1º ao último dia) e exibe o chip "Mostrando apenas débitos de novembro de 2026" com o link **Ver todos** (`?filtro=1` desliga o padrão).
- Mini dashboard com cinco cartões a partir de `Transaction::summary()`: **Despesas no mês** (pagas), **Receitas no mês** (recebidas), **Receitas pendentes** (previstas + atrasadas), **Despesas pendentes** (pendentes + atrasadas) e **Receitas × Despesas** (resultado do mês).
- Os filtros de data, tipo, conta, categoria, centro de custo e busca continuam disponíveis; qualquer envio do formulário desliga o padrão.
- A coluna **Vencimento** mostra a data e, quando o lançamento está em aberto, o prazo relativo ("vence hoje", "em 5 dias", "8 dias em atraso") em âmbar/vermelho; lançamentos sem vencimento exibem "—".
- Ações da linha: **✓ Pagar** (ou **Receber**, em receitas) dá baixa em um clique, gravando `payment_date` e movimentando o saldo da conta. O menu **•••** reúne Editar, Duplicar, Marcar como paga/recebida e Excluir.
- O menu **•••** é posicionado com `position: fixed` a partir do botão (`initRowMenus`), porque o `overflow-x` da tabela recortava o popover; ele reposiciona ao rolar e abre para cima quando falta espaço embaixo.
- Depois da baixa, o usuário volta para a mesma listagem filtrada (`return_to`, aceito apenas para caminhos internos de `/lancamentos`).
- No formulário de novo lançamento, **Vencimento** e **Forma de pagamento** ficam na área principal (sem abrir "Mais opções"), e a **Data do lançamento** desceu para a última linha, ao lado do status. "Mais opções" ficou apenas com recorrência e observação.
- **Status do novo lançamento é sempre em aberto**: Pendente (despesa) ou Prevista (receita), enviado por campo oculto e exibido como texto. A baixa é feita depois, na lista. Na edição o seletor de status continua disponível para correções.
- **Seleção com soma**: cada linha tem checkbox e o cabeçalho marca/desmarca a página inteira. A barra `data-selection-bar` mostra a quantidade, o total líquido (receitas positivas, despesas negativas, transferências fora da soma) e o detalhamento por tipo, atualizando a cada marcação. "Limpar seleção" zera tudo e a barra só aparece quando há algo marcado.

### 3. Lançamentos em MAIÚSCULA e forma "DÉBITO EM CONTA"
- `FinanceService` normaliza descrição e observação com `mb_strtoupper` (acentos preservados) antes de gravar; o formulário também aplica maiúsculas enquanto se digita.
- O catálogo `payment_methods` (global ou por usuário) substituiu a lista fixa: 9 formas padrão, incluindo **DÉBITO EM CONTA**. Os slugs legados (`pix`, `boleto`, `credit`, `debit`, `cash`, `transfer`, `other`) continuam aceitos para não quebrar lançamentos antigos.
- Novo submenu **Categorias → Formas de pagamento** (`/formas-pagamento`): criar, editar, ativar/desativar e excluir (bloqueado quando já existe lançamento usando a forma).

### 4. Investimentos com receita estimada
- Contas do tipo `investment` aceitam **tipo de investimento** e **taxa contratada** opcionais (`accounts.investment_type_id`, `investment_rate`, `investment_rate_period`).
- Catálogo `investment_types` com 14 tipos padrão (CDB, LCI, LCA, Tesouro Selic/IPCA+/Prefixado, CDI, Poupança, Fundo DI, Ações, ETF, Previdência, Cripto, Outros), editável em **Investimentos → Tipos de investimento** (`/investimentos/tipos`).
- `investments` ganhou `investment_type_id`, `benchmark_rate` (% do CDI/Selic/IPCA) e `rate_period` (`monthly`/`yearly`).
- `InvestmentProjection` calcula a receita estimada: CDI/Selic 10,65% a.a. e IPCA 4,50% a.a. como referências no model, prefixado e taxa mensal. Exemplo: CDB de 110% do CDI sobre R$ 10.000 → **R$ 92,74/mês**.
- A tela de investimentos mostra "Receita estimada do mês", a coluna "Estimado/mês" e o botão **Lançar estimado**, que abre o rendimento já preenchido (`/investimentos/{id}/rendimento?estimado=1`). O usuário confirma o valor real do mês; a estimativa é apenas sugestão.

### 4.1 Carteira por conta, "Atualizar valor" e rendimento mensal (migration 0020)
- `/investimentos` passou a montar a **carteira agrupada por conta**: cada conta de investimento aparece como um bloco (posição, rendimento acumulado e rendimento do mês) com **todas as aplicações dentro dela**. `App\Services\InvestmentPortfolio` faz o agrupamento; conta com aplicações usa a soma delas, conta sem detalhe usa o próprio saldo — ninguém some da tela.
- Cada aplicação tem o formulário **Atualizar valor**: digitar `1.002` para um CDB de `1.000` grava a diferença (`+R$ 2,00`, `0,20%` no mês) como **rendimento do mês**, em vez de criar aporte. `App\Services\InvestmentValuationService::updateInvestment()` recalcula o acumulado do mês (`investment_returns` com upsert por investimento/mês) e grava a linha de auditoria em `investment_valuations`.
- Conta de investimento **sem** aplicação detalhada também aceita atualização (`updateAccount()`): a diferença entra como `account_movements` do tipo `investment`, então o saldo da conta acompanha. Conta que já tem aplicações recusa o atalho com mensagem clara.
- Regras: valor igual ao de hoje é recusado, data futura é recusada e aplicação em moeda estrangeira não aceita valor manual (o valor de hoje vem da cotação).
- O topo mostra **Rendimento do mês** com percentual; cada conta e cada cartão de aplicação mostram o seu percentual (`month_return`/`month_percentage` no `InvestmentPortfolio`).
- Nova tela **Relatório de investimentos** (`/investimentos/relatorio`): filtros de período/conta/tipo, resumo, rendimento mês a mês, posição por aplicação, avaliações de valor e `@media print`.
- Migration **0020** (`investment_valuations`): `previous_value`, `new_value`, `change_amount`, `change_percentage`, `month_return_amount`, `month_return_percentage`, `reference_month`, `reference_year`, `source` e `notes`, com `investment_id` nulo para ajustes de conta. Versão PostgreSQL em `database/postgresql/0020_investment_valuations.pg.sql` e SQL avulso `database/sql/atualizar_0020_valores_investimentos.sql`.
- Testes: `tests/InvestmentsTest.php` (47 verificações, limpa tudo no fim) e as checagens da 0020 no `tests/FeaturesTest.php`.

### 5. Uma conta, várias modalidades (corrente, poupança e investimento)
- `accounts.parent_id` (migration **0008**) permite que uma conta principal agrupe as modalidades do mesmo banco. A principal continua sendo uma conta normal; cada modalidade tem saldo, agência, número e tipo próprios.
- Em `/contas`, o cartão da principal mostra o **total consolidado** (principal + modalidades) e a lista das modalidades com saldo e link de edição. O botão **+ Modalidade** abre um menu com Corrente, Poupança, Investimento e Outros, já levando o vínculo, o banco e o nome sugerido (`NUBANK POUPANÇA`).
- No formulário, o campo **Faz parte de outra conta?** vincula uma conta existente ou cria a modalidade; o banco é herdado quando fica em branco.
- Regras: apenas um nível (modalidade não pode ter modalidade), nada de auto-vínculo, conta que já agrupa modalidades não pode virar modalidade e a exclusão da principal é bloqueada enquanto houver modalidades.
- Os seletores de conta em lançamentos, transferências, importação e relatórios mostram a hierarquia (`↳ NUBANK POUPANÇA`); o saldo total continua somando principal + modalidades.
- Migration idempotente `0008_account_groups.sql` + equivalente PostgreSQL, incluída no `somase_mysql_unico.sql` e no `somase_atualizar_banco.sql`.

### 6. Cartão de crédito como modalidade (migration 0009)
- `accounts.account_type` passou a aceitar **`credit_card`**. O cartão é cadastrado como conta independente ou como modalidade da conta principal (**+ Modalidade → Cartão de crédito**), então o mesmo banco pode ter corrente, poupança e vários cartões.
- Campos novos: `credit_limit` (limite), `credit_available` (disponível informado), `card_last4` (4 últimos dígitos), `card_brand` (Visa, Mastercard, Elo, Amex, Hipercard, Diners, Discover, Aura, JCB, Banescard, Cabal, Credz, Outros) e `invoice_due_day` (dia de vencimento da fatura, 1 a 31).
- O cartão aparece em **todos** os seletores de conta (lançamentos, transferências, importação e relatórios) com o rótulo "· Cartão de crédito"; ao escolhê-lo, a forma de pagamento é sugerida como **Cartão de crédito**.
- Em `/contas` o card do cartão mostra **limite disponível**, **fatura atual** e **limite total**, além de chips com bandeira, final e dia de vencimento. O cartão não entra no total consolidado nem no saldo total do painel: o saldo dele é dívida, não dinheiro disponível.
- O disponível exibido é o valor informado (ou o limite) **menos a fatura atual**, para acompanhar as compras lançadas.

### 7. Importação em lote com memória de categoria e centro de custo
- Tabela **`import_rules`** (migration 0009): cada linha importada com categoria e/ou centro de custo vira uma regra `descrição normalizada → categoria + centro`, com contador de uso e data do último uso.
- Na prévia, a ordem de sugestão é: **regra aprendida** → histórico de lançamentos → `DocumentAnalyzer` (palavras-chave). A grade marca essas linhas com o selo **Aprendido**.
- Ao confirmar, o sistema grava/atualiza a regra e informa quantas descrições novas foram memorizadas. Na importação seguinte as mesmas descrições já vêm preenchidas — inclusive descrições de cartão que mudam de formato (`UBER - NUPAY`, `EBW*SPOTIFY - NUPAY`).
- Importando em um cartão, os lançamentos entram com forma de pagamento **Cartão de crédito** e vencimento calculado pelo dia da fatura (compra depois do vencimento cai na fatura seguinte).

### Migration e ordem de deploy
- As migrations desta rodada são **`database/migrations/0008_account_groups.sql`** (modalidades) e **`0009_credit_cards.sql`** (cartão + memória da importação).
- Ela é idempotente (consulta `information_schema` + `PREPARE/EXECUTE`), pode ser importada duas vezes no phpMyAdmin sem erro e não altera dados existentes (centros antigos viram `kind = 'general'`).
- **Ordem obrigatória**: 1) importar a migration no MySQL de produção; 2) enviar os arquivos; 3) conferir permissão de escrita em `storage/uploads`.
- Versão PostgreSQL regenerada por `python3 tools/build_postgres_sql.py --validar` (o gerador entende o padrão `information_schema` + `PREPARE`, `MODIFY COLUMN` de ENUM e gera `ADD COLUMN IF NOT EXISTS`, `CREATE INDEX IF NOT EXISTS` e `DROP CONSTRAINT IF EXISTS`).

### 8. Fatura do cartão: pagamento total, parcial e rateio entre contas (migration 0010)
- **Compra no cartão nasce pendente.** A importação de fatura grava `status = 'pending'` e `payment_date = NULL`; o vencimento continua sendo o da fatura (compra depois do fechamento cai no mês seguinte — compra em 05/11 com vencimento dia 10 vence em 10/12). Extrato de conta bancária continua entrando como `paid`/`received`.
- **A fatura é o que falta pagar**, não o saldo da conta: soma de `valor da compra − o que já foi abatido` (`card_invoice_payment_items`). Em `/contas`, o campo de fatura e o limite disponível passam a usar esse valor.
- **Tela da fatura**: `/cartoes/{id}/fatura`, aberta pelo botão **Pagar fatura** em cada compra de cartão na lista de lançamentos, pelo menu ••• ou pela barra de seleção (quando todas as linhas marcadas são do mesmo cartão). Mostra fatura em aberto, já pago, limite, compras com checkbox, histórico de pagamentos.
- **Três modos de pagamento**: fatura toda; somente as compras marcadas; ou **outro valor (parcial)**. O valor abate sempre as compras **mais antigas primeiro** e a compra só vira `paid` quando a soma dos abatimentos fecha o valor dela.
- **Rateio entre contas**: cada pagamento pode sair de uma ou várias contas (ex.: metade no Nubank, metade no C6). O sistema exige que a soma do rateio feche com o valor pago, gera **uma transferência por conta de origem** (`type = 'transfer'`, com `transfer_id` comum e entrada no cartão), grava o movimento negativo em cada conta e registra as tabelas `card_invoice_payments`, `card_invoice_payment_items` e `card_invoice_payment_sources`. Não vira receita nem despesa nova.
- **Baixa direta bloqueada**: marcar uma compra de cartão como paga em `/lancamentos` redireciona para a fatura, porque a quitação depende do valor e da(s) conta(s) de origem.
- **Correção dos dados antigos**: `database/sql/atualizar_0010_fatura_cartao.sql` cria as três tabelas + índice e devolve para `pending` as compras de cartão que estavam `paid` **sem nenhum abatimento registrado** (as importadas erradas na rodada anterior). É idempotente.

### Testes da fatura
```
php tests/CardInvoiceTest.php    # 17 verificações com banco (cria e apaga os próprios dados)
php tests/FeaturesTest.php       # 178 verificações, sem banco
php tests/SmokeTest.php          # inclui compra pendente, pagamento parcial com 2 contas e fatura zerada
```

### Novas variáveis de ambiente
```
ATTACHMENT_MAX_MB=10
OCR_SPACE_API_KEY=
OCR_SPACE_ENGINE=2
```

### Testes desta rodada
```
php tests/DocumentsTest.php      # 62 verificações, sem banco
bash tools/validar_tudo.sh       # PHP, JS, paridade SQL e smoke test
```

## Patrimônio: bens, custos vinculados e valorização (29/11/2026 — rodada 9)

O menu **Investimentos** ganhou o item **Patrimônio**, abaixo de *Tipos de investimento*.
É o módulo dos bens que não são aplicação financeira (casa, lote, carro, máquina, joias)
e que precisa responder uma pergunta só: **quanto já está investido neste bem e quanto
ele deve render até uma eventual venda?**

1. **Cadastro** (`/patrimonio/novo`): nome, tipo (14 opções agrupadas em imóvel, veículo
   e outro), valor do bem, data da compra e situação. Para imóvel aparecem, opcionais,
   endereço, matrícula/registro e escritura — o bloco liga e desliga pelo tipo escolhido.
2. **Compra à vista ou a prazo**: à vista o valor de compra é o próprio registro. A prazo
   informa número de parcelas, primeiro vencimento e conta; o sistema cria **N parcelas
   pendentes** em Lançamentos (`NOME - PARCELA i/N`) com papel `aquisicao`. O vencimento
   repete o dia do primeiro vencimento e, quando o mês não tem esse dia, cai no **último
   dia do mês** (31/01 → 28/02 → 31/03), sem escorregar para o mês seguinte.
3. **Rendimento esperado**: percentual ou valor, por semana, mês ou ano. A conversão para
   ano é 52 / 12 / 1; a projeção é linear (juros simples) e a **média sugerida de venda**
   é o investido + valorização de 12 meses.
4. **Vínculo por lançamento**: `transactions.patrimony_id` + `patrimony_role`
   (`aquisicao`, `custo`, `receita`). O papel é derivado do tipo do lançamento (despesa →
   custo, receita → receita) quando não vem informado. O formulário e a lista de
   Lançamentos têm o select **Patrimônio (opcional)**, filtro por bem e o selo 🏛️ com
   link direto (com "· parcela" nas parcelas da compra).
5. **Regra do valor investido**, calculada em tempo real no model: **valor de compra +
   custos − receitas**. As parcelas da compra a prazo **não somam de novo** (o valor de
   compra já está no bem). Exemplo do pedido: lote de R$ 10.000 + muro de R$ 4.000 =
   **R$ 14.000 investidos**.
6. **Teto de investimento**: percentual sobre o valor de compra (ex.: avisar ao passar
   10%) ou valor fixo. Ao atingir, o cartão do bem fica destacado, aparece aviso no topo
   de `/patrimonio` e o sino recebe *Teto do patrimônio atingido* (uma vez por dia por
   bem, via `NotificationService::alertasDePatrimonio`).
7. **Telas**: `/patrimonio` (métricas, grupos, cartões com barra de teto),
   `/patrimonio/{id}` (ficha do bem, projeção mês a mês, lançamentos vinculados),
   `/patrimonio/relatorio` (um bem por linha com compra, custos, receitas, investido,
   retorno % a.a., valorização anual, projeção 12m, venda sugerida, situação, totais e
   resumo por grupo, com botão Imprimir) e o bloco **Patrimônio — resultado dos bens** no
   painel.

### Migration e ordem de deploy (0015)
- Migration: **`database/migrations/0015_patrimony_assets.sql`** — tabela
  `patrimony_assets` (25 colunas), `transactions.patrimony_id`,
  `transactions.patrimony_role` e o índice `idx_transactions_patrimony`.
- SQL avulso: **`database/sql/atualizar_0015_patrimonio.sql`** (idempotente, termina com
  `tabela_patrimony` = 1 e `colunas_patrimony` = 2).
- Versão PostgreSQL regenerada: `database/postgresql/0015_patrimony_assets.pg.sql`.
- O `Schema::boot()` aplica a 0015 sozinho no primeiro acesso; `/_atualizar.php?sql=1`
  também executa. Rodar o SQL antes dos arquivos não quebra nada.

### Testes da rodada 9
```bash
php tests/FeaturesTest.php      # 465 verificações (inclui patrimônio, teto e projeções)
php tests/SmokeTest.php         # custo vinculado, parcelas, teto e desamarração
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```

## Filtro de período em Lançamentos (01/12/2026 — rodada 11)
Os campos "de/até" do filtro de `/lancamentos` viraram um **seletor de período**
(`App\Support\DatePeriod`), sem migration — o schema continua em **0017**:

1. **Opções** — `mes` (padrão, abre nos débitos do mês), `dia`, `semana`, `trimestre`
   (mês atual + 2 anteriores), `personalizado` e `todos`. `DatePeriod::resolver()`
   recebe o período e as datas, corrige intervalo invertido e converte link antigo com
   `date_from`/`date_to` (sem `periodo`) em **personalizado**.
2. **Rótulos** — `DatePeriod::rotulo()`/`resumo()` geram "Débitos de dezembro de 2026",
   "Hoje · 01/12/2026", "Semana de 30/11/2026 a 06/12/2026", "Últimos 3 meses ·
   outubro a dezembro de 2026", "De 01/11/2026 a 30/11/2026" e "Todos os períodos".
   O controller grava `periodo`, `date_from` e `date_to` em `$filters`, então paginação,
   ordenação e links internos continuam coerentes.
3. **Tela** — `<select name="periodo" data-period-select>` mais o bloco
   `[data-period-custom]` (De/Até) que só aparece no personalizado. O chip do filtro
   mostra apenas o rótulo do período, "Limpar filtros" só aparece quando algo foge do
   padrão e "🏠 Somente imóveis" fixa `periodo=mes`.
4. **JavaScript** — `initPeriodFilter()` em `public/assets/js/app.js`: trocar o select
   esconde/mostra De/Até, limpa as datas nos períodos prontos (o servidor calcula) e
   envia o formulário; no personalizado foca o campo **De** e espera as datas.
5. **Links ajustados** — "Ver gastos" em centros de custo (`periodo=mes`) e "Ver
   atrasados" no painel (`periodo=todos`).

### Testes da rodada 11
```bash
php tests/FeaturesTest.php      # 573 verificações (inclui o bloco do seletor de periodo)
php tests/SmokeTest.php         # planos, voucher e travas continuam passando
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```
Deploy: só arquivos (PHP, JS e CSS) — **nenhuma migration nova**, não é preciso importar
SQL.

## Funcionalidades extras e leitura com IA (03/12/2026 — rodada 13)

Camada genérica de **funcionalidades** (separada dos módulos), com cota mensal e liberação
por plano, campanha com prazo ou usuário. Primeira funcionalidade: **leitura de documentos
com IA** (`ai_ocr`), paga, com Claude e Gemini e reserva automática.

- Catálogo único em `App\Support\Features`; regras em `App\Services\FeatureService`
  (interruptor geral → orçamento → módulo → usuário → campanha → plano → negado).
- Tabelas novas (0019): `app_settings`, `ai_providers`, `plan_features`,
  `feature_overrides`, `feature_usage`, `feature_usage_log` e `users.ai_opt_out`.
- Chave da IA criptografada com AES-256-GCM (`APP_SECRET`), mascarada na tela e ausente
  de log/auditoria. `CLAUDE_API_KEY`/`GEMINI_API_KEY` no `.env` têm prioridade.
- Telas: **Administração → Funcionalidades** (`/admin/funcionalidades`),
  **Leitura com IA** (`/admin/ia`), seção **Funcionalidades extras** no plano,
  cota em **Meu plano** e opt-out em **Meus dados**.
- Leitor padrão reescrito sem IA: QR da NFC-e (online e offline), arrecadação 48→44 com
  valor e vencimento no campo livre, OCR em camadas, `fixNumeric`, pagamento dividido
  (crédito + PIX) e chip da origem de cada campo.
- Testes: `tests/AiFeaturesTest.php` (54 verificações, banco em transação desfeita,
  provedores falsos, nenhuma API real), `tests/DocumentsTest.php` (85) e
  `tests/FeaturesTest.php` (766).

## Leitor gratuito com PaddleOCR e zxing-wasm (04/12/2026 — rodada 14)

O leitor padrão (sem IA, Plano Livre) trocou de motor: saiu o `tesseract.js`, entraram o
**PaddleOCR PP-OCRv6 tiny** (`ppu-paddle-ocr` + `onnxruntime-web`) para o texto e o
**zxing-wasm** para QR Code, ITF do boleto e linha digitável. Nada é baixado de CDN de
modelos — tudo é servido pelo próprio site.
1. **Bundle** — fonte em `entry.js` (build `esbuild`, IIFE `window.SomaseLeitor` com
   `iniciar/ler/codigos/destruir/aoProgredir`), gerado com
   `--alias:onnxruntime-web=onnxruntime-web/wasm` (uma única instância do ORT, sem `jsep`),
   `executionProviders:['wasm']`, `ort.env.wasm.wasmPaths='/assets/ocr/v6-tiny/'` e
   `numThreads=1` — por isso o servidor **não** precisa de COOP/COEP.
2. **Assets** — `public/assets/ocr/v6-tiny/` (~20 MB): `PP-OCRv6_tiny_det.ort` (1,8 MB),
   `PP-OCRv6_tiny_rec.ort` (4,4 MB), `ppocrv6_tiny_dict.txt`, `ort-wasm-simd-threaded.wasm`
   (12 MB) e `.mjs`, `zxing_reader.wasm`, `pdf.min.js`/`pdf.worker.min.js` (3.11.174) e
   `somase-leitor.js`. `public/.htaccess` declara `application/wasm`, `application/octet-stream`
   para `.ort` e cache de um ano.
3. **Fluxo no navegador** (`public/assets/js/documents.js`) — PDF com texto via pdf.js →
   PDF escaneado/foto em canvas com correção de EXIF e lado maior ~1600 px → zxing-wasm na
   imagem inteira, metade de cima e metade de baixo → PaddleOCR (segunda tentativa em cinza)
   → `POST /lancamentos/ler-documento` com `reader=padrao`, `code` e `lines` (texto, caixa e
   confiança por linha). O chip mostra `OCR 95% · 30 linhas`; o tempo da leitura fica em
   `localStorage` (`somase.leitor.ms`) e acima de 12 s aparece o aviso de aparelho lento.
   Os modelos são pré-carregados por `IntersectionObserver` quando o cartão aparece.
4. **Interpretação no PHP** — `TextExtractor::prepare()` normaliza `Rs`→`R$`, `NOme`→`Nome`,
   acentos, maiúsculas e dois-pontos colado; `O/l/I/S/B` só viram números em campos
   numéricos. `payee()` usa a linha `Nome:` e `nomePlausivel()` (2+ palavras de 4+ letras)
   como último recurso; `payments()` pareia forma e valor em linhas vizinhas sem duplicar a
   2ª via; `DocumentAnalyzer::chaveCortada()` registra o trecho visível da chave e emite o
   aviso "Chave da NFC-e cortada na foto".
5. **Testes** — `tests/DocumentsTest.php` (85 verificações) cobre `Rs`, `NOme`, dois-pontos
   colado, horário intacto, pagamentos em linhas separadas, nome-lixo, `Nome:` e chave
   cortada, além de conferir a presença dos arquivos do leitor.
6. **Sem migration nesta rodada** — o deploy só precisa enviar os assets do leitor. O schema foi para **0020** na rodada de investimentos de 05/12.

## Módulo de eventos (02/12/2026 — rodada 12)
`/eventos` agrupa as contas de um acontecimento com começo e fim — viagem, festa,
casamento, obra, curso, evento corporativo ou projeto pessoal — sem tirar nada do fluxo
normal: o lançamento continua indo para conta, categoria e centro de custo, e o evento é
uma camada de acompanhamento (gasto, pendente, orçamento e gastos por categoria).
Migration **0018**:

1. **Modelo** — `app/Models/Event.php` com `TIPOS` (8), `SITUACOES` (planned, active, done,
   canceled), `ICONES`, `forUser()`, `ativos()`, `findForUser()`, `options()`,
   `create/update/delete` (excluir desvincula os lançamentos), `totals()`, `porCategoria()`,
   `textoPeriodo()` e `textoContagem()`. Os agregados vêm por subquery (`spent`, `paid`,
   `pending`, `income`, `entries`), então a lista mostra os totais sem N+1.
2. **Telas** — `events/index.php` (cartões com orçamento, barra de uso, "excedeu" em
   vermelho e abas por situação), `events/form.php` (nome, tipo, período, orçamento,
   situação, observação, excluir) e `events/show.php` (métricas, barra de uso, contas do
   evento, gastos por categoria e encerrar/reabrir).
3. **Lançamentos** — `?evento=ID` filtra a lista (`filters['event_id']`), a faixa
   `.events-strip` traz uma pill por evento ativo, o seletor `name="evento"` e o chip
   `.filter-chip.is-event` completam o filtro, e cada linha mostra a etiqueta
   `.transaction-event`. O formulário ganhou `select[name=event_id]` e o aviso
   "Lançando dentro do evento" quando aberto com `?evento=`.
4. **Acesso** — item **Eventos** no menu lateral e o botão **+ Novo** transformado em menu
   de atalhos (`data-quick-root`): novo lançamento, novo evento, nova conta e novo
   patrimônio. O módulo `events` entrou em `App\Support\PlanModules` (10 módulos).
5. **Migration 0018** — `database/migrations/0018_events.sql` cria `events` e acrescenta
   `transactions.event_id` com o índice `idx_transactions_event`; SQL avulso idempotente em
   `database/sql/atualizar_0018_eventos.sql` e versão PostgreSQL em
   `database/postgresql/0018_events.pg.sql`.

### Testes da rodada 12
```bash
php tests/FeaturesTest.php      # 669 verificações (inclui o bloco de eventos)
php tests/SmokeTest.php         # planos, voucher e travas continuam passando
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```
Deploy: arquivos + **migration 0018** (importe o SQL avulso ou abra `/_atualizar.php`).

## Módulo de planos e voucher promocional (30/11/2026 — rodada 10)
O painel administrativo ganhou **Administração → Planos**, com o controle de acesso por
plano (migration **0017**):

1. **Plano Livre** (`slug = livre`) — todas as funcionalidades (`modules NULL`), sem
   custo, plano padrão de todo cadastro, com **60 dias corridos** concedidos na
   atualização para quem já existia. `PlanService::garantirPlanoLivre()` roda no cadastro
   local e no login social.
2. **Planos personalizados** — nome, descrição, valor em centavos, periodicidade
   (mensal, anual, vitalício ou gratuito), prazo em dias (ou indefinido) e os módulos
   liberados por checkbox. O catálogo de módulos vive em `App\Support\PlanModules`
   (9 módulos + mapa rota→módulo + whitelist de rotas sempre liberadas).
3. **Voucher promocional** — com a campanha ligada, cada usuário do plano livre recebe um
   código de **6 caracteres alfanuméricos** (sem 0/O e 1/I). O resgate vale o prazo do
   plano (padrão) ou os dias definidos na campanha; a validade do código é opcional. O
   mesmo plano soma dias ao prazo atual; outro plano troca a assinatura. Cada código é
   pessoal (`vouchers.user_id`), serve uma vez e fica registrado em
   `voucher_redemptions`.
4. **Compartilhar** — copiar texto pronto (nome, plano, código e link), enviar por
   e-mail (`mailto:`, sem SMTP no servidor) e exportar CSV.
5. **Trava por vencimento** — `PlanAccessMiddleware` manda o usuário para
   `/plano/expirado`, onde ele digita o código; nada é apagado. **Trava por módulo** —
   menu filtrado e tela `/plano/sem-acesso`. Perfil, manual, notificações e saída ficam
   sempre liberados; administração nunca é limitada.
6. **Perfil do usuário** — aba **Meu plano** com plano atual, dias restantes, data de
   expiração, módulos, histórico e campo de código promocional; `/admin/usuarios/{id}`
   ganhou o painel **Assinatura do usuário** (aplicar plano, prazo próprio e histórico).

### Migration e ordem de deploy (0017)
- Migration: **`database/migrations/0017_plans_vouchers.sql`** — `plans`, `user_plans`,
  `vouchers`, `voucher_redemptions` e `plan_settings`, com o Plano Livre e os 60 dias.
- SQL avulso: **`database/sql/atualizar_0017_planos_vouchers.sql`** (idempotente,
  termina com `tabelas_0017` = 5 e `plano_livre` = 1).
- Versão PostgreSQL regenerada: `database/postgresql/0017_plans_vouchers.pg.sql`.
- `Schema::boot()` aplica a 0017 sozinho; `/_atualizar.php` conhece a migration e o
  `?sql=1` baixa o script pendente.

### Testes da rodada 10
```bash
php tests/FeaturesTest.php      # 540 verificações (inclui módulos, textos e arquivos da 0017)
php tests/SmokeTest.php         # plano livre no cadastro, voucher, resgate e trava por vencimento
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```

## Correção da edição do patrimônio e caixa do texto (29/11/2026 — rodada 9.1)
Duas correções pedidas em produção, sem mudar o desenho do módulo:

1. **Editar patrimônio voltou a salvar.** O formulário escondia o bloco de parcelas
   quando a compra era à vista, mas os campos continuavam ativos: o `installments`
   ficava com `min="2"` e valor `1`, o navegador recusava o envio (`An invalid form
   control with name='installments' is not focusable`) e nada acontecia na tela.
   Agora `sincronizar()` marca `disabled` nos campos do bloco oculto (parcelas e dados
   do imóvel) e o servidor força `installments = 1` no pagamento à vista.
2. **Rendimento e teto com máscara decimal.** `expected_return_value` e `alert_value`
   usavam `data-money` (deslocamento de centavos): digitar `10` virava `0,10` e o
   cartão chegava a mostrar `1.000.000,00%`. Passaram a usar `data-decimal`
   (`initDecimalInputs` em `app.js`): `10`, `10,5` e `1.234,56` são lidos como estão,
   o valor atual aparece formatado na edição e o servidor barra percentual acima de
   1000% com uma mensagem que explica o formato.
3. **Caixa do texto por usuário (0016).** `users.text_case` (`upper` padrão / `lower`)
   é escolhida em **Meu perfil → Meus dados → Configurações e personalize**. O
   `TextCase` normaliza no servidor (lançamentos, patrimônio, contas, categorias,
   centros de custo, formas de pagamento e tipos de investimento) e o `initTextCase()`
   aplica a preferência enquanto se digita (`<body data-text-case="...">`). E-mails,
   senhas, datas e valores ficam de fora.

### Migration e ordem de deploy (0016)
- Migration: **`database/migrations/0016_user_text_case.sql`** — coluna
  `users.text_case ENUM('upper','lower') NOT NULL DEFAULT 'upper'`.
- SQL avulso: **`database/sql/atualizar_0016_caixa_texto.sql`** (idempotente, termina
  com `colunas_0016` = 1 e `padrao_0016` = upper).
- Versão PostgreSQL regenerada: `database/postgresql/0016_user_text_case.pg.sql`.
- O `Schema::boot()` aplica a 0016 sozinho no primeiro acesso; `/_atualizar.php?sql=1`
  também executa.

### Testes da rodada 9.1
```bash
php tests/FeaturesTest.php      # 481 verificações (inclui TextCase e parsing decimal)
php tests/SmokeTest.php         # grava em minúsculas e em MAIÚSCULAS conforme a preferência
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```

### Status do novo lançamento (ajuste de 30/11)
O campo **Status** em `/lancamentos/novo` voltou a ser um `<select>`: continua vindo
como **Pendente** (despesa) ou **Prevista** (receita) — para o lançamento não nascer
como pago, que era o problema anterior — mas permite escolher **Paga/Recebida**,
**Vencida/Atrasada** ou **Cancelada** antes de salvar. Quando o status é pago/recebido
e ninguém informou `payment_date`, o `FinanceService` grava a **data do lançamento** e
movimenta o saldo (mesma regra do botão Pagar/Receber). Trocar o tipo receita/despesa
reconstrói as opções e volta ao padrão em aberto. Sem migration: schema em **0016**.

## Barra de cotações no topo (29/11/2026 — rodada 8)
O cabeçalho ganhou uma barra com **dólar, euro e USDT** em reais, com seta de alta/baixa e
variação do dia, renovada a cada 5 minutos sem recarregar a página.
1. **`exchange_rates` ganhou a variação** (migration **0014**): `day_open_rate`,
   `day_open_date`, `previous_rate` e `change_pct`. A abertura é a primeira cotação do
   dia; a variação é `(rate - abertura) / abertura`. Virou o dia, a cotação atual passa a
   ser a abertura (0,00%) — nada de seta inventada.
2. **`QuoteService::ticker()`** devolve os três pares com `rate`, `change_pct` e
   `direction` (`up`/`down`/`flat`). `ensureFresh()` aceita validade própria: a barra usa
   **300 s**, enquanto contas e investimentos continuam com 900 s.
3. **`GET /api/ticker`** (`QuoteController@ticker`) renova a cotação quando o cache passa
   de 5 minutos e devolve `{updated_at, ttl, items[]}`.
4. **`app_header.php`** renderiza a barra com o que já está no banco (página abre rápido) e
   `initFxTicker()` (em `app.js`) atualiza por `fetch` a cada 5 minutos, ao voltar para a
   aba e com piscada quando o valor muda.
5. **Responsivo**: em todas as larguras aparecem nome, `R$`, valor e percentual; o horário
   "atualizado HH:MM" só cabe acima de 1500px. Abaixo de 1300px a barra vira a segunda
   linha do cabeçalho (o título e o chip do usuário não são espremidos), no celular fica
   mais compacta e, abaixo de 480px, mostra só seta + nome + valor.
6. **Sem internet** a barra mantém o último valor gravado; a gravação tem fallback para o
   formato antigo (banco sem a 0014) e registra tudo em `storage/logs` via `Diagnostics`.
7. **Fuso horário**: o MySQL grava `NOW()` no fuso do servidor (UTC na maioria das
   hospedagens) e o PHP roda em `America/Sao_Paulo`. Por isso a validade da cotação é
   medida **dentro do banco** (`TIMESTAMPDIFF(SECOND, MAX(fetched_at), NOW())`) — antes a
   comparação com `time()` dava diferença negativa de 3 horas e o cache nunca vencia — e o
   `/api/ticker` devolve `updated_at` em **ISO-8601 com fuso**
   (`2026-11-29T16:16:58-03:00`), então o "atualizado HH:MM" aparece no relógio do
   visitante.
### Migration e ordem de deploy (0014)
- Migration: **`database/migrations/0014_exchange_rate_trend.sql`** — 4 colunas em
  `exchange_rates`, com `UPDATE` de primeira carga (abertura = cotação atual).
- SQL avulso: **`database/sql/atualizar_0014_cotacoes_ticker.sql`** (idempotente, termina
  com `colunas_0014` = 4).
- Versão PostgreSQL regenerada: `database/postgresql/0014_exchange_rate_trend.pg.sql`.
- O `Schema::boot()` aplica a 0014 sozinho no primeiro acesso; `/_atualizar.php?sql=1`
  também executa. Rodar o SQL antes dos arquivos não quebra nada.
### Testes da rodada 8
```bash
php tests/FeaturesTest.php      # 396 verificações (inclui a barra de cotações)
php tests/SmokeTest.php         # direção da seta, ordem dos pares e colunas da 0014
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```
## Hierarquia das contas nos seletores (29/11/2026 — rodada 7)
O filtro **Todas as contas** de `/lancamentos` mostrava as modalidades (investimento e
cartão) soltas no fim da lista, longe da conta principal, e nomes repetidos apareciam
iguais. A causa era o `ORDER BY parent_id IS NOT NULL, status, name` de
`Account::forUser()`: qualquer conta com `parent_id` ia para o fim, então as modalidades
de todos os bancos ficavam empilhadas no rodapé do seletor.
1. **`Account::forUser()` monta a árvore em memória**: busca as contas do usuário em
   ordem alfabética, liga cada modalidade ao seu `parent_id` e percorre em profundidade
   (principal → filhas → netas, com proteção contra ciclos). Cada conta recebe `depth`,
   `display_name` (`↳ NOME · Tipo`) e `parent_name`.
2. **Nomes repetidos** entre irmãos recebem o sufixo `(conta #id)`, para diferenciar
   cadastros duplicados antigos sem renomear nada.
3. **`Account::findSibling()`** + **`AccountController::garantirModalidadeUnica()`**
   bloqueiam a criação/edição de modalidade com mesmo nome e tipo na mesma conta
   principal, com mensagem orientando editar a existente.
4. **Views**: filtro de lançamentos, formulário, transferência, importação, relatórios e
   investimentos usam `display_name`; os sufixos de tipo que ficaram redundantes no
   formulário e na importação foram removidos (o cartão mostra só o final).
5. **Sem migration**: o schema continua em **0013**; a correção é só de leitura e
   validação, então basta subir os arquivos.
### Testes da rodada 7
```bash
php tests/FeaturesTest.php      # 359 na rodada 7 · 396 hoje
php tests/SmokeTest.php         # ordem pai→filhas, display_name, duplicata e grupos
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```
## Notificações, painel do usuário e 2FA (29/11/2026 — rodada 6)

O topo do sistema ganhou duas peças e a barra lateral perdeu uma. O bloco do usuário
saiu do pé do menu e virou um **chip ao lado do botão Novo**, com menu para Meu painel,
Alterar senha, Verificação em duas etapas, Notificações e Manual. Ao lado do chip está
o **sino de notificações**, com contador de não lidas e painel com os últimos avisos.

1. **Painel do usuário** (`/perfil`), em quatro abas: dados, senha, segurança (2FA) e
   notificações. A troca de senha exige a senha atual, mínimo de 8 caracteres com letras
   e números, botão **mostrar** em cada campo e registro na auditoria.
2. **2FA por TOTP** (`app/Support/Totp.php`, RFC 6238, sem dependência externa). A tela
   mostra QR code e a chave em grupos de 4 (com botão copiar); o login pede o código de
   6 dígitos e dá 5 minutos para digitar. Desativar exige a senha atual.
3. **Preferências de notificação** (`user_notification_settings`): resumo diário do
   dólar, alerta de cotação com teto e piso, alta e baixa de investimento em percentual,
   vencimentos com antecedência configurável e repetição diária, saldo mínimo por conta e
   resumo semanal por e-mail (guardado para quando houver SMTP).
4. **Regras de geração** (`app/Services/NotificationService.php`): resumo forte de
   pendências, vencimentos (2 dias antes, no dia e todo dia depois), fatura de cartão em
   aberto, dólar do dia, teto/piso, alta/baixa de investimento e saldo baixo. Cada aviso
   tem `dedupe_key` única por usuário: o mesmo alerta do mesmo dia nunca se repete, e a
   checagem roda no máximo a cada 5 minutos por sessão.
5. **Caixa de entrada** (`/notificacoes`) com filtros Todas / Não lidas, marcar lida,
   marcar todas, limpar e aviso de teste. O painel do sino usa `GET /api/notificacoes`
   e marca lida por `POST /notificacoes/{id}/lida` com token CSRF.

### Migration e ordem de deploy (0013)

- Migration: **`database/migrations/0013_notifications_profile_2fa.sql`** — 4 colunas em
  `users` (`two_factor_enabled`, `two_factor_secret`, `two_factor_confirmed_at`,
  `password_changed_at`), tabelas `user_notification_settings` e `notifications`.
- SQL avulso: **`database/sql/atualizar_0013_notificacoes_2fa.sql`** (idempotente,
  termina com `colunas_users` = 4 e `tabelas_0013` = 2).
- Versão PostgreSQL regenerada: `database/postgresql/0013_notifications_profile_2fa.pg.sql`.
- O `Schema::boot()` aplica a 0013 sozinho no primeiro acesso; `/_atualizar.php?sql=1`
  também executa. Rodar o SQL antes dos arquivos não quebra nada.

### Testes da rodada

```bash
php tests/FeaturesTest.php      # 339 na rodada 6 · 396 hoje
php tests/SmokeTest.php         # preferências, dedupe de notificação e TOTP (com banco)
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```

## Moeda do investimento, corretoras e cotação (29/11/2026 — rodada 5)

A conta de investimento passou a entender que nem todo dinheiro está em real. Quatro
frentes foram entregues juntas, porque uma depende da outra:

1. **Moeda por conta** (`BRL`, `USD`, `EUR` ou `CRYPTO`). O saldo é digitado na moeda
   da conta, convertido para real pela cotação do momento e guardado nos dois valores
   (`balance_original` e `current_balance`). Cripto exige o código do ativo (BTC, ETH,
   SOL…), porque a cotação é por ativo.
2. **Cotação em tempo real** com check "Acompanhar cotação em tempo real". A coleta usa
   a AwesomeAPI (dólar, euro e criptos), com plano B em `open.er-api.com` (moedas) e
   CoinGecko (cripto). Cada coleta vale 15 minutos (`QuoteService::TTL`) e é renovada ao
   abrir Contas ou Investimentos, pelo botão **Atualizar cotação** ou pela API
   `GET /api/cotacoes`.
3. **Corretoras e exterior**: lista de corretoras nacionais (XP, Rico, Clear…),
   internacionais (Nomad, Avenue, Interactive Brokers…) e exchanges (Binance, Coinbase…).
   Corretora internacional marca o check **Investimento no exterior** automaticamente e
   a lista de contas mostra os selos de moeda, corretora, exterior e cotação ao vivo.
4. **Catálogo de ativos** alimentado por APIs públicas sem chave: B3 pela `brapi.dev`
   (ações, FIIs, ETFs), cripto pela CoinGecko e renda fixa por semente local. O
   formulário tem autocomplete (`GET /api/investimentos?q=`) e o botão **Atualizar
   catálogo** (`POST /investimentos/catalogo/sincronizar`).

Ainda nesta rodada, **todos os campos de valor** passaram a usar máscara de centavos:
ao digitar, o número entra pela direita e a vírgula aparece sozinha (`150000` vira
`1.500,00`). Vale para saldo inicial, limite do cartão, lançamentos, transferências,
aplicação, resgate e rendimento.

### Migration e ordem de deploy (0012)

- Migration: **`database/migrations/0012_investment_currency_brokers.sql`** — 8 colunas
  em `accounts`, 6 em `investments`, tabelas `exchange_rates` e `investment_catalog`
  (com 18 ativos semente).
- SQL avulso: **`database/sql/atualizar_0012_moedas_corretoras.sql`** (idempotente,
  termina com `colunas_0012` = 14).
- Versão PostgreSQL regenerada: `database/postgresql/0012_investment_currency_brokers.pg.sql`.
- O `Schema::boot()` aplica a 0012 sozinho no primeiro acesso; o `/_atualizar.php?sql=1`
  também executa. Rodar o SQL antes dos arquivos não quebra nada.

### Testes da rodada

```bash
php tests/FeaturesTest.php      # 237 verificações (moeda, cotação, catálogo, máscara, 0012)
php tests/SmokeTest.php         # conta em dólar + aplicação convertida (usa cotação gravada)
php tests/CardInvoiceTest.php   # fatura do cartão continua passando
bash tools/validar_tudo.sh      # PHP, JS, paridade PostgreSQL e pacote MySQL único
```

## Primeiros passos, manual e data digitável (28/11/2026 — rodada 4)

Três pedidos que andam juntos: acolher quem está começando, explicar o sistema dentro
dele e não travar quem não sabe usar o seletor de data.

### 1. Data de nascimento digitada (cadastro e completar cadastro)

- O campo deixou de ser `type="date"` e virou texto com **máscara `dd/mm/aaaa`**
  (`data-date-mask`, `inputmode="numeric"`, `maxlength="10"`), então dá para digitar
  no teclado do computador ou no teclado numérico do celular.
- `initDateMasks()` em `public/assets/js/app.js` coloca as barras sozinho, aceita
  colar `05031990`, entende `05/03/90` (vira 1990 ou 2030 conforme a idade) e avisa
  "Digite a data no formato dd/mm/aaaa." quando o valor não fecha.
- No servidor, `RegisterController::normalizeBirthDate()` aceita `05/03/1990`,
  `05-03-1990`, `05031990` e `1990-03-05`, valida com `checkdate()` e grava sempre
  no formato do banco (`Y-m-d`). Vale para `/cadastro` e para `/completar-cadastro`.

### 2. Primeiros passos no painel (migration 0011)

- Quem entra sem conta vê, no topo do painel, o bloco **Primeiros passos**: três
  etapas na ordem **conta → categorias → primeiro lançamento**, com barra de
  progresso, texto curto e botão em cada etapa (`/contas/nova`, `/categorias`,
  `/lancamentos/novo`).
- O bloco desaparece sozinho quando o usuário tem conta **e** lançamento, e pode ser
  escondido antes pelo botão **Já sei, esconder**. A dispensa fica em
  `users.onboarding_dismissed_at` (não volta a cada login nem em outro navegador).
- Para ver de novo: **Rever primeiros passos** no topo do manual (ou
  `POST /boas-vindas/reabrir`).
- Modelo: `app/Models/Onboarding.php` (`status`, `dismiss`, `reopen`, `dispensado`).
  Se a coluna 0011 ainda não existir no banco, o bloco funciona igual (nunca esconde
  por engano).

### 3. Manual do sistema em `/manual`

- Novo item **Manual** no menu lateral, logo abaixo de **Suporte técnico**.
- O conteúdo vive em **`docs/MANUAL.md`** (markdown) e é renderizado por
  `app/Support/Markdown.php` — renderizador próprio, sem Composer, com títulos
  ancorados, índice lateral, listas, tabelas, citações, código e links. Nada do
  arquivo é injetado como HTML: tudo é escapado antes da formatação.
- A página tem **Imprimir / salvar PDF** (CSS `@media print` esconde menu e índice) e
  mostra a data de atualização e a versão do banco.
- O manual cobre: primeiros passos, contas e modalidades, lançamentos, cartão e
  fatura, importação em lote, catálogos, investimentos, relatórios, transferências,
  suporte, FAQ, histórico de versões e **como manter o manual**.

### Regra permanente do projeto

`AGENTS.md` (raiz do repositório) e a seção 13 do manual registram a regra: **toda
funcionalidade nova ou alterada precisa atualizar `docs/MANUAL.md`** (a seção do
módulo e o histórico de versões com a migration da rodada). O `FeaturesTest` falha se
a versão atual do schema não aparecer no histórico do manual — é o que impede o
manual de envelhecer.

### Migration e ordem de deploy (0011)

- Migration: **`database/migrations/0011_onboarding_manual.sql`** (coluna
  `users.onboarding_dismissed_at`, idempotente com `information_schema` + `PREPARE`).
- SQL avulso: **`database/sql/atualizar_0011_primeiros_passos.sql`** (pode rodar duas
  vezes; termina com `coluna_0011` = 1).
- O manual não depende de banco, mas os arquivos `docs/MANUAL.md`, `AGENTS.md` e
  `app/Support/Markdown.php` precisam subir junto.
- Versão PostgreSQL regenerada: `database/postgresql/0011_onboarding_manual.pg.sql`.

### Testes da rodada

```
php tests/FeaturesTest.php    # 178 verificações (manual, onboarding, máscara, 0011)
php tests/SmokeTest.php       # inclui status/dismiss/reopen dos primeiros passos
bash tools/validar_tudo.sh    # PHP, JS, paridade SQL, pacote único e smoke test
```

## Atualização automática do banco (28/11/2026 — rodada 3)
Antes era preciso importar o SQL a cada envio de arquivos. Agora o próprio sistema atualiza o banco.
- **Na entrada**: `public/index.php` chama `Schema::boot()`. Se o código está na versão `0010` e o banco ainda está na `0009`, as migrations pendentes são aplicadas antes de renderizar a página. O resultado fica em `storage/cache/schema.json`, então a verificação custa apenas ler um arquivo nas visitas seguintes (rechecagem a cada 30 minutos e sempre que a versão de schema muda).
- **No erro**: se alguma consulta falhar por coluna/tabela inexistente, o `ErrorHandler` chama `Migrator::autoApply()`, aplica o que falta e recarrega a mesma URL uma única vez (`?_mig=1` evita laço). O 503 "Banco de dados precisa ser atualizado" só aparece quando a aplicação automática realmente não consegue resolver.
- **Sem corrida**: a aplicação usa `GET_LOCK('somase_migrate')` do MySQL, então dois acessos simultâneos não executam a migration duas vezes. Se uma tentativa falhar, há um intervalo de 60 segundos antes de tentar de novo.
- **Como desligar**: `AUTO_MIGRATE=false` no `.env`. Nesse modo voltam o fluxo manual e o aviso de banco desatualizado.
- **SQL avulso**: `database/sql/atualizar_0010_fatura_cartao.sql` resolve o banco atrasado em um único arquivo (tabelas do pagamento de fatura + índice + correção das compras de cartão importadas como pagas), idempotente e seguro para rodar duas vezes. É o mesmo conteúdo de `/_atualizar.php?sql=1`, que baixa o SQL das migrations pendentes na hora.
- **Painel**: `/_atualizar.php` ganhou o bloco **Atualização automática** (ligada/desligada, última tentativa, arquivos aplicados e erros) e o link **Baixar o SQL pendente**.

### Quando uma migration nova for criada
1. Acrescente a migration em `database/migrations/` e o descritor em `app/Core/Schema.php` (tabela/colunas que ela cria).
2. Acrescente o mesmo descritor em `MIGRACOES` no `public/_atualizar.php`.
3. Não é preciso mexer em versão: `Schema::version()` usa o prefixo da última migration da lista (`0010`, `0011`...), o que invalida o cache automaticamente.
4. Gere o PostgreSQL (`python3 tools/build_postgres_sql.py --validar`) e rode `bash tools/validar_tudo.sh`.

## Solução de problemas: 503 "Banco de dados inconsistente"

Se aparecer `Table '...payment_methods' doesn't exist` (ou qualquer tabela/coluna da 0006/0007), o código novo chegou ao servidor antes da migration. **Os dados existentes não são afetados**: falta apenas a estrutura nova.

1. A partir desta versão a maior parte dos casos se resolve sozinha: a primeira página aberta aplica as migrations pendentes e recarrega. Se ainda aparecer o 503, abra `/_atualizar.php` logado como administrador (ou informe o `APP_SECRET`). A tela lista as migrations 0004 a 0010 com o status de cada uma e o que exatamente falta.
2. Clique em **Aplicar migrations pendentes** — ou use **Baixar o SQL pendente** e importe o arquivo no phpMyAdmin. O atualizador executa somente o que está faltando, na ordem correta, sem apagar nada.
3. Confira a seção **Seus dados**: ela mostra a contagem de usuários, contas, lançamentos, centros de custo, investimentos e catálogos. Se `transactions` e `accounts` estiverem zerados, o banco foi recriado — nesse caso, restaure o backup mais recente pelo cPanel (Arquivos → Backup) e depois aplique a migration.

Enquanto a migration não é aplicada, o sistema continua abrindo: o layout mostra o aviso **"Banco desatualizado"** no topo e os catálogos usam a lista antiga de formas de pagamento em vez de derrubar a página.

**Nunca use `database/sql/somase_instalacao_completa.sql` para atualizar um banco com dados** — esse arquivo apaga todas as tabelas antes de criar. Para atualizar, use a migration da rodada ou `somase_atualizar_banco.sql`.
