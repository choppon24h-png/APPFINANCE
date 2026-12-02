<?php
use App\Core\Router;
use App\Middlewares\AdminMiddleware;
use App\Middlewares\AuthMiddleware;
use App\Middlewares\CsrfMiddleware;
use App\Middlewares\ProfileCompletionMiddleware;
use App\Middlewares\PlanAccessMiddleware;
use App\Middlewares\SessionTimeoutMiddleware;

/* ------------------------------------------------------------------
 | Rotas publicas (sem sessao)
 | ------------------------------------------------------------------ */
Router::publicRoutes([
    '/login',
    '/login/2fa',
    '/logout',
    '/cadastro',
    '/cadastro/completar',
    '/termos',
    '/privacidade',
    '/auth/*',
]);

Router::get('/', fn() => header('Location: /dashboard'));

Router::group(['middleware' => [CsrfMiddleware::class]], function () {
    Router::get('/login', 'AuthController@showLogin');
    Router::post('/login', 'AuthController@login');

    // Segundo fator do login (código de 6 dígitos)
    Router::get('/login/2fa', 'AuthController@showTwoFactor');
    Router::post('/login/2fa', 'AuthController@verifyTwoFactor');

    Router::get('/cadastro', 'RegisterController@show');
    Router::post('/cadastro', 'RegisterController@store');
});

Router::get('/logout', 'AuthController@logout');

// Login social (OAuth 2.0 + PKCE + OIDC)
Router::get('/auth/{provider}', 'OAuthController@start');
Router::get('/auth/{provider}/callback', 'OAuthController@callback');

// Paginas institucionais
Router::get('/termos', 'LegalController@termos');
Router::get('/privacidade', 'LegalController@privacidade');

/* ------------------------------------------------------------------
 | Area autenticada
 | ------------------------------------------------------------------ */
Router::group([
    'middleware' => [AuthMiddleware::class, ProfileCompletionMiddleware::class, SessionTimeoutMiddleware::class, PlanAccessMiddleware::class, CsrfMiddleware::class],
], function () {
    Router::get('/selecionar-empresa', 'AuthController@selectTenant');
    Router::post('/selecionar-empresa', 'AuthController@setTenant');

    // Conclusao de cadastro (usuarios criados por Google/Microsoft)
    Router::get('/cadastro/completar', 'RegisterController@completeForm');
    Router::post('/cadastro/completar', 'RegisterController@completeStore');

    Router::get('/dashboard', 'DashboardController@index');
    // Primeiros passos do primeiro acesso e manual do sistema
    Router::post('/boas-vindas/dispensar', 'DashboardController@dismissOnboarding');
    Router::post('/boas-vindas/reabrir', 'DashboardController@reopenOnboarding');
    Router::get('/manual', 'ManualController@index');
    // Painel do usuário no topo (senha, 2FA e notificações)
    Router::get('/perfil', 'ProfileController@index');
    Router::post('/perfil/senha', 'ProfileController@updatePassword');
    Router::post('/perfil/2fa/iniciar', 'ProfileController@startTwoFactor');
    Router::post('/perfil/2fa/confirmar', 'ProfileController@confirmTwoFactor');
    Router::post('/perfil/2fa/desativar', 'ProfileController@disableTwoFactor');
    Router::post('/perfil/notificacoes', 'ProfileController@saveNotifications');
    // Preferências do painel (caixa do texto: MAIÚSCULAS ou minúsculas)
    Router::post('/perfil/configuracoes', 'ProfileController@savePreferences');
    Router::post('/perfil/ia', 'ProfileController@saveAiOptOut');
    // Plano de acesso: tela de vencimento, módulo bloqueado e resgate do voucher
    Router::get('/plano/expirado', 'PlanController@expirado');
    Router::get('/plano/sem-acesso', 'PlanController@semAcesso');
    Router::post('/plano/resgatar', 'PlanController@resgatar');
    // Caixa de entrada de notificações
    Router::get('/notificacoes', 'NotificationController@index');
    Router::post('/notificacoes/lidas', 'NotificationController@readAll');
    Router::post('/notificacoes/teste', 'NotificationController@test');
    Router::post('/notificacoes/limpar', 'NotificationController@clear');
    Router::post('/notificacoes/{id}/lida', 'NotificationController@read');
    // Cotação e catálogo de ativos (contas de investimento)
    Router::post('/cotacoes/atualizar', 'QuoteController@refresh');
    Router::post('/investimentos/catalogo/sincronizar', 'QuoteController@sync');

    Router::get('/lancamentos', 'TransactionController@index');
    Router::get('/lancamentos/novo', 'TransactionController@create');
    Router::post('/lancamentos', 'TransactionController@store');
    // Leitura de documentos e anexos (boletos, contas, cupons)
    Router::post('/lancamentos/ler-documento', 'DocumentController@read');
    Router::post('/lancamentos/ler-documento/ocr', 'DocumentController@ocr');
    Router::get('/lancamentos/importar', 'ImportController@form');
    Router::post('/lancamentos/importar/extrato', 'ImportController@preview');
    Router::post('/lancamentos/importar/confirmar', 'ImportController@confirm');
    Router::get('/lancamentos/{id}/anexo', 'DocumentController@attachment');
    Router::get('/lancamentos/{id}/editar', 'TransactionController@edit');
    Router::post('/lancamentos/{id}/atualizar', 'TransactionController@update');
    Router::post('/lancamentos/{id}/excluir', 'TransactionController@destroy');
    Router::post('/lancamentos/{id}/duplicar', 'TransactionController@duplicate');
    Router::post('/lancamentos/{id}/status', 'TransactionController@status');
    Router::get('/cartoes/{id}/fatura', 'CardInvoiceController@show');
    Router::post('/cartoes/{id}/fatura/pagar', 'CardInvoiceController@pay');
    Router::get('/transferencias/nova', 'TransactionController@transferForm');
    Router::post('/transferencias', 'TransactionController@transfer');

    // Eventos (0018): agrupar lançamentos de uma viagem, festa, obra...
    Router::get('/eventos', 'EventController@index');
    Router::get('/eventos/novo', 'EventController@create');
    Router::post('/eventos', 'EventController@store');
    Router::get('/eventos/{id}', 'EventController@show');
    Router::get('/eventos/{id}/editar', 'EventController@edit');
    Router::post('/eventos/{id}/atualizar', 'EventController@update');
    Router::post('/eventos/{id}/situacao', 'EventController@status');
    Router::post('/eventos/{id}/excluir', 'EventController@destroy');

    Router::get('/contas', 'AccountController@index');
    Router::get('/contas/nova', 'AccountController@create');
    Router::post('/contas', 'AccountController@store');
    Router::get('/contas/{id}/editar', 'AccountController@edit');
    Router::post('/contas/{id}/atualizar', 'AccountController@update');
    Router::post('/contas/{id}/toggle', 'AccountController@toggle');
    Router::post('/contas/{id}/excluir', 'AccountController@destroy');

    Router::get('/investimentos', 'InvestmentController@index');
    Router::get('/investimentos/novo', 'InvestmentController@create');
    Router::post('/investimentos', 'InvestmentController@store');
    // Patrimônio (0015): bens, custos vinculados e rendimento esperado
    Router::get('/patrimonio', 'PatrimonyController@index');
    Router::get('/patrimonio/novo', 'PatrimonyController@create');
    Router::post('/patrimonio', 'PatrimonyController@store');
    Router::get('/patrimonio/relatorio', 'PatrimonyController@report');
    Router::get('/patrimonio/{id}', 'PatrimonyController@show');
    Router::get('/patrimonio/{id}/editar', 'PatrimonyController@edit');
    Router::post('/patrimonio/{id}/atualizar', 'PatrimonyController@update');
    Router::post('/patrimonio/{id}/excluir', 'PatrimonyController@destroy');
    Router::get('/investimentos/tipos', 'InvestmentTypeController@index');
    Router::post('/investimentos/tipos', 'InvestmentTypeController@store');
    Router::post('/investimentos/tipos/{id}/atualizar', 'InvestmentTypeController@update');
    Router::post('/investimentos/tipos/{id}/toggle', 'InvestmentTypeController@toggle');
    Router::post('/investimentos/tipos/{id}/excluir', 'InvestmentTypeController@destroy');
    Router::get('/investimentos/{id}/editar', 'InvestmentController@edit');
    Router::post('/investimentos/{id}/atualizar', 'InvestmentController@update');
    Router::get('/investimentos/{id}/resgatar', 'InvestmentController@redeemForm');
    Router::post('/investimentos/{id}/resgatar', 'InvestmentController@redeem');
    Router::get('/investimentos/{id}/rendimento', 'InvestmentController@returnForm');
    Router::post('/investimentos/{id}/rendimento', 'InvestmentController@addReturn');
    Router::get('/investimentos/{id}/historico', 'InvestmentController@history');
    // Atualização manual do valor (0020) e relatório da carteira
    Router::get('/investimentos/relatorio', 'InvestmentController@report');
    Router::post('/investimentos/{id}/valor', 'InvestmentController@updateValue');
    Router::post('/investimentos/contas/{id}/valor', 'InvestmentController@updateAccountValue');

    Router::get('/categorias', 'CatalogController@categories');
    Router::post('/categorias', 'CatalogController@categoryStore');
    Router::post('/categorias/{id}/atualizar', 'CatalogController@categoryUpdate');
    Router::post('/categorias/{id}/toggle', 'CatalogController@categoryToggle');
    Router::post('/categorias/{id}/excluir', 'CatalogController@categoryDelete');
    Router::get('/formas-pagamento', 'PaymentMethodController@index');
    Router::post('/formas-pagamento', 'PaymentMethodController@store');
    Router::post('/formas-pagamento/{id}/atualizar', 'PaymentMethodController@update');
    Router::post('/formas-pagamento/{id}/toggle', 'PaymentMethodController@toggle');
    Router::post('/formas-pagamento/{id}/excluir', 'PaymentMethodController@destroy');

    Router::get('/centros-custo', 'CatalogController@costCenters');
    Router::post('/centros-custo', 'CatalogController@costCenterStore');
    Router::post('/centros-custo/{id}/atualizar', 'CatalogController@costCenterUpdate');
    Router::post('/centros-custo/{id}/toggle', 'CatalogController@costCenterToggle');
    Router::post('/centros-custo/{id}/excluir', 'CatalogController@costCenterDelete');

    Router::get('/relatorios', 'ReportController@index');
    Router::get('/relatorios/csv', 'ReportController@csv');

    Router::group(['prefix' => '/api'], function () {
        Router::get('/cnpj/{cnpj}', 'CnpjController@consultar');
        // Autocomplete de bancos (catalogo COMPE da migration 0005)
        Router::get('/bancos', 'BankController@search');
        // Consulta de CEP com fallback (ViaCEP -> BrasilAPI -> OpenCEP)
        Router::get('/cep', 'CepController@lookup');
        // Cotação do dólar, euro e criptos (AwesomeAPI -> open.er-api -> CoinGecko)
        Router::get('/cotacoes', 'QuoteController@rates');
        // Barra do topo: dólar, euro e USDT com variação do dia (renova a cada 5 min)
        Router::get('/ticker', 'QuoteController@ticker');
        // Busca de ativos para o cadastro de investimento (B3, cripto e renda fixa)
        Router::get('/investimentos', 'QuoteController@search');
        // Painel de notificações do topo (sino)
        Router::get('/notificacoes', 'NotificationController@feed');
    });

    // Rota antiga de usuarios: agora aponta para o painel administrativo
    Router::get('/usuarios', fn() => header('Location: /admin/usuarios'));
    Router::get('/usuarios/create', fn() => header('Location: /admin/usuarios'));

    /* --------------------------------------------------------------
     | Painel administrativo (superadmin ou access_admin_panel)
     | -------------------------------------------------------------- */
    Router::group(['middleware' => [AdminMiddleware::class]], function () {
        Router::get('/admin', 'AdminController@index');

        Router::get('/admin/usuarios', 'AdminController@users');
        Router::get('/admin/usuarios/csv', 'AdminController@usersCsv');
        Router::get('/admin/usuarios/{id}', 'AdminController@show');
        Router::post('/admin/usuarios/{id}/atualizar', 'AdminController@update');
        Router::post('/admin/usuarios/{id}/toggle', 'AdminController@toggle');
        Router::post('/admin/usuarios/{id}/senha', 'AdminController@resetPassword');

        Router::get('/admin/auditoria', 'AdminController@audit');

        /* Planos de acesso: livre, personalizados e voucher promocional */
        Router::get('/admin/planos', 'AdminPlanController@index');
        Router::get('/admin/planos/novo', 'AdminPlanController@create');
        Router::post('/admin/planos', 'AdminPlanController@store');
        Router::post('/admin/planos/config', 'AdminPlanController@settings');
        Router::get('/admin/planos/{id}', 'AdminPlanController@show');
        Router::post('/admin/planos/{id}/atualizar', 'AdminPlanController@update');
        Router::post('/admin/planos/{id}/toggle', 'AdminPlanController@toggle');
        Router::post('/admin/planos/{id}/excluir', 'AdminPlanController@destroy');
        Router::post('/admin/planos/{id}/vouchers', 'AdminPlanController@gerarVouchers');
        Router::get('/admin/planos/{id}/vouchers.csv', 'AdminPlanController@vouchersCsv');
        Router::post('/admin/planos/{id}/prazo', 'AdminPlanController@prazoTodos');
        Router::post('/admin/vouchers/{id}/cancelar', 'AdminPlanController@cancelarVoucher');
        Router::post('/admin/usuarios/{id}/plano', 'AdminPlanController@atribuir');

        /* Funcionalidades extras: liberação por plano, campanha e por usuário */
        Router::get('/admin/funcionalidades', 'AdminFeatureController@index');
        Router::get('/admin/funcionalidades/{key}', 'AdminFeatureController@show');
        Router::post('/admin/funcionalidades/{key}/kill', 'AdminFeatureController@killSwitch');
        Router::post('/admin/funcionalidades/{key}/campanha', 'AdminFeatureController@campanha');
        Router::post('/admin/funcionalidades/{key}/campanha/{id}/encerrar', 'AdminFeatureController@encerrarCampanha');
        Router::post('/admin/funcionalidades/{key}/usuario', 'AdminFeatureController@usuario');
        Router::post('/admin/funcionalidades/{key}/usuario/{id}/remover', 'AdminFeatureController@removerUsuario');

        /* Leitura de documentos com IA: provedores, chaves, preços e orçamento */
        Router::get('/admin/ia', 'AdminAiController@index');
        Router::post('/admin/ia', 'AdminAiController@salvar');
        Router::post('/admin/ia/config', 'AdminAiController@config');
        Router::post('/admin/ia/{provider}/testar', 'AdminAiController@testar');
    });
});
