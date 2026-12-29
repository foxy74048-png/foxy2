<?php

use App\Commerce\Http\AuthController;
use App\Commerce\Http\BillingController;
use App\Commerce\Http\CategoryController;
use App\Commerce\Http\CityBagController;
use App\Commerce\Http\CityController;
use App\Commerce\Http\ReviewController;
use App\Commerce\Http\FiscalSettingsController;
use App\Commerce\Http\FulfillmentController;
use App\Commerce\Http\ListingImportController;
use App\Commerce\Http\QuestionController;
use App\Commerce\Http\ChannelController;
use App\Commerce\Http\ConsignmentController;
use App\Commerce\Http\CityPlaceController;
use App\Commerce\Http\CityRequestController;
use App\Commerce\Http\CourierController;
use App\Commerce\Http\CustomerController;
use App\Commerce\Http\DashboardController;
use App\Commerce\Http\FinanceController;
use App\Commerce\Http\FiscalController;
use App\Commerce\Http\FoxController;
use App\Commerce\Http\ImportController;
use App\Commerce\Http\InvitationController;
use App\Commerce\Http\ListingController;
use App\Commerce\Http\OrderController;
use App\Commerce\Http\OrderReturnController;
use App\Commerce\Http\ProductController;
use App\Commerce\Http\QuickProductController;
use App\Commerce\Http\ProfileController;
use App\Commerce\Http\ReportController;
use App\Commerce\Http\ResellerPortalController;
use App\Commerce\Http\SelectionController;
use App\Commerce\Http\StockController;
use App\Commerce\Http\StoreController;
use App\Commerce\Http\StoreCityRequestController;
use App\Commerce\Http\StoreCourierController;
use App\Commerce\Http\StorefrontController;
use App\Commerce\Http\StoreSettingsController;
use App\Commerce\Http\SupplyController;
use App\Commerce\Http\SupportController;
use App\Commerce\Http\TeamController;
use App\Commerce\Http\VerificationController;
use App\Commerce\Http\WhatsAppController;
use App\Platform\Billing\StripeWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Foxy Commerce em ecommerce.foxy.net.br (docs/09, seção 8). Carregado por routes/web.php, preso ao endereço
| e com nomes "commerce.*".
*/

Route::get('/', function () {
    if (auth()->check() || config('commerce.signup_open')) {
        return redirect()->route('commerce.dashboard');
    }

    // Antes do lançamento, quem chega pelo endereço vê os produtos na vitrine da marca.
    return redirect()->away(rtrim(config('foxy.products.vitrine_url'), '/').'/#produtos');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/entrar', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/entrar', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::get('/cadastro', [AuthController::class, 'showSignup'])->name('signup');
    Route::post('/cadastro', [AuthController::class, 'signup'])->middleware('throttle:5,1');
    Route::get('/senha', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/senha', [AuthController::class, 'sendReset'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/senha/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/senha-nova', [AuthController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

// Webhook do Stripe (público, sem CSRF; confere a assinatura do Stripe).
Route::post('/stripe/webhook', StripeWebhookController::class)->middleware('throttle:120,1')->name('stripe.webhook');

// Avisos dos marketplaces (públicos, sem CSRF): só guardam e enfileiram; o pedido é buscado na API do canal.
Route::post('/webhooks/commerce/{channel}', [ChannelController::class, 'webhook'])->middleware('throttle:600,1')->name('channels.webhook');

// Convite de equipe: público (o token é a prova); funciona logado ou não.
Route::get('/convite/{token}', [InvitationController::class, 'show'])->name('invitation.show');
Route::post('/convite/{token}', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitation.accept');

Route::middleware('auth')->group(function () {
    Route::post('/sair', [AuthController::class, 'logout'])->name('logout');
    Route::get('/verificar-email', [VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verificar-email/{id}/{hash}', [VerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/verificar-email', [VerificationController::class, 'send'])->middleware('throttle:6,1')->name('verification.send');
});

Route::middleware(['auth', 'verified:commerce.verification.notice'])->prefix('app')->group(function () {
    Route::get('/lojas', [StoreController::class, 'choose'])->name('stores.choose');
    Route::post('/lojas', [StoreController::class, 'switch'])->name('stores.switch');
    Route::get('/nova-loja', [StoreController::class, 'create'])->name('stores.new');
    Route::post('/nova-loja', [StoreController::class, 'store'])->middleware('throttle:5,1')->name('stores.create');

    Route::middleware(['commerce.store', 'commerce.subscription'])->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // Loja própria: configuração (fatia 6)
        Route::middleware('commerce.can:commerce.store.manage')->group(function () {
            Route::get('/loja', [StoreSettingsController::class, 'edit'])->name('store.settings');
            Route::post('/loja', [StoreSettingsController::class, 'update'])->name('store.settings.update');
            Route::post('/loja/menu', [StoreSettingsController::class, 'menu'])->name('store.menu');
            Route::get('/loja/cartaz', [StoreSettingsController::class, 'poster'])->name('store.poster');
            Route::post('/loja/publicar', [StoreSettingsController::class, 'publish'])->name('store.publish');
            Route::get('/avaliacoes', [ReviewController::class, 'index'])->name('reviews');
            Route::post('/avaliacoes/{review}/resposta', [ReviewController::class, 'reply'])->name('reviews.reply');
            Route::post('/avaliacoes/{review}/contestar', [ReviewController::class, 'report'])->middleware('throttle:20,1')->name('reviews.report');
        });

        // Relatórios (fatia 11)
        Route::middleware('commerce.can:commerce.reports.view')->group(function () {
            Route::get('/relatorios', [ReportController::class, 'index'])->name('reports');
            Route::get('/relatorios/estoque.csv', [ReportController::class, 'stockCsv'])->name('reports.stock-csv');
        });

        // Suporte: chamados vão para a central do Foxy Admin
        Route::get('/suporte', [SupportController::class, 'index'])->name('support');
        // Meu perfil (qualquer pessoa da equipe): nome, e-mail e senha.
        Route::get('/perfil', [ProfileController::class, 'show'])->name('profile');
        Route::post('/perfil', [ProfileController::class, 'update'])->middleware('throttle:10,1')->name('profile.update');
        Route::post('/perfil/senha', [ProfileController::class, 'password'])->middleware('throttle:6,1')->name('profile.password');
        Route::post('/suporte', [SupportController::class, 'store'])->middleware('throttle:10,1')->name('support.store');

        // Janela da raposa (fatia 10)
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('/raposa/mensagem', [FoxController::class, 'message'])->name('fox.message');
            Route::post('/raposa/nova', [FoxController::class, 'reset'])->name('fox.reset');
            Route::post('/raposa/escolher', [FoxController::class, 'setup'])->name('fox.setup');
        });

        Route::middleware('commerce.can:commerce.billing.manage')->group(function () {
            Route::get('/assinatura', [BillingController::class, 'show'])->name('billing');
            Route::post('/assinatura/assinar', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('billing.checkout');
            Route::post('/assinatura/plano', [BillingController::class, 'change'])->middleware('throttle:10,1')->name('billing.change');
            Route::post('/assinatura/gerenciar', [BillingController::class, 'portal'])->middleware('throttle:10,1')->name('billing.portal');
            Route::get('/assinatura/obrigado', [BillingController::class, 'thanks'])->name('billing.thanks');
        });

        // Importar planilhas (produtos e estoque, a receber, a pagar) e fotos em lote; permissão por tipo no controller.
        Route::get('/importar', [ImportController::class, 'index'])->name('imports');
        Route::get('/importar/fotos', [ImportController::class, 'photos'])->name('imports.photos');
        Route::post('/importar/fotos', [ImportController::class, 'photo'])->middleware('throttle:240,1')->name('imports.photo');
        Route::get('/importar/modelo/{type}', [ImportController::class, 'template'])->whereIn('type', array_keys(ImportController::TYPES))->name('imports.template');
        Route::post('/importar/{type}', [ImportController::class, 'upload'])->whereIn('type', array_keys(ImportController::TYPES))->middleware('throttle:20,1')->name('imports.upload');
        Route::get('/importar/{type}/{token}', [ImportController::class, 'preview'])->whereIn('type', array_keys(ImportController::TYPES))->name('imports.preview');
        Route::post('/importar/{type}/{token}', [ImportController::class, 'apply'])->whereIn('type', array_keys(ImportController::TYPES))->middleware('throttle:20,1')->name('imports.apply');

        // Consignação: maletas enviadas (pedidos) e recebidas das fornecedoras (catálogo, checado no controller).
        Route::middleware('commerce.can:commerce.orders.manage')->group(function () {
            Route::get('/consignacao', [ConsignmentController::class, 'index'])->name('consignments');
            Route::get('/consignacao/nova', [ConsignmentController::class, 'create'])->name('consignments.create');
            Route::post('/consignacao', [ConsignmentController::class, 'store'])->middleware('throttle:30,1')->name('consignments.store');
            Route::get('/consignacao/{consignment}', [ConsignmentController::class, 'show'])->name('consignments.show');
            Route::post('/consignacao/{consignment}/pecas', [ConsignmentController::class, 'add'])->middleware('throttle:30,1')->name('consignments.add');
            Route::post('/consignacao/{consignment}/novo-link', [ConsignmentController::class, 'newLink'])->middleware('throttle:10,1')->name('consignments.link');
            Route::post('/consignacao/{consignment}/acerto', [ConsignmentController::class, 'settle'])->middleware('throttle:30,1')->name('consignments.settle');
            // Seleções do catálogo: algumas peças num link só delas, para mandar às clientes.
            Route::get('/selecoes', [SelectionController::class, 'index'])->name('selections');
            Route::get('/selecoes/nova', [SelectionController::class, 'create'])->name('selections.create');
            Route::post('/selecoes', [SelectionController::class, 'store'])->middleware('throttle:30,1')->name('selections.store');
            Route::get('/selecoes/{selection}', [SelectionController::class, 'show'])->name('selections.show');
            Route::post('/selecoes/{selection}', [SelectionController::class, 'update'])->middleware('throttle:30,1')->name('selections.update');
            Route::post('/selecoes/{selection}/situacao', [SelectionController::class, 'toggle'])->middleware('throttle:30,1')->name('selections.toggle');
        });
        Route::get('/consignacao-recebida', [ConsignmentController::class, 'received'])->middleware('commerce.can:commerce.stock.adjust')->name('consignments.received');

        // Catálogo (fatia 3)
        Route::middleware('commerce.can:commerce.catalog.view')->group(function () {
            Route::get('/produtos', [ProductController::class, 'index'])->name('products');
            Route::get('/categorias', [CategoryController::class, 'index'])->name('categories');
        });
        Route::middleware('commerce.can:commerce.catalog.manage')->group(function () {
            Route::get('/produtos/novo', [ProductController::class, 'create'])->name('products.create');
            Route::post('/produtos', [ProductController::class, 'store'])->name('products.store');
            Route::middleware('commerce.can:commerce.stock.adjust')->group(function () {
                Route::get('/produtos/celular', [QuickProductController::class, 'create'])->name('products.phone');
                Route::post('/produtos/celular', [QuickProductController::class, 'store'])->middleware('throttle:60,1,celular')->name('products.phone.store');
            });
            Route::post('/produtos/rapido', [ProductController::class, 'quickStore'])->middleware(['commerce.can:commerce.stock.adjust', 'throttle:30,1'])->name('products.quick');
            Route::get('/produtos/{product}', [ProductController::class, 'edit'])->name('products.edit');
            Route::post('/produtos/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::post('/produtos/{product}/variantes', [ProductController::class, 'updateVariants'])->name('products.variants');
            Route::post('/produtos/{product}/grade', [ProductController::class, 'extendGrid'])->name('products.grid');
            Route::post('/produtos/{product}/conjunto', [ProductController::class, 'refreshSet'])->name('products.set');
            Route::post('/produtos/{product}/kit', [ProductController::class, 'updateComponents'])->name('products.kit');
            Route::post('/produtos/{product}/arquivar', [ProductController::class, 'archive'])->name('products.archive');
            Route::post('/produtos/{product}/fotos', [ProductController::class, 'uploadImages'])->middleware('throttle:30,1')->name('products.images');
            Route::post('/produtos/{product}/fotos/{image}/variacao', [ProductController::class, 'tagImage'])->name('products.images.tag');
            Route::post('/produtos/{product}/fotos/{image}/capa', [ProductController::class, 'coverImage'])->name('products.images.cover');
            Route::post('/produtos/{product}/fotos/{image}/apagar', [ProductController::class, 'deleteImage'])->name('products.images.delete');
            Route::post('/categorias', [CategoryController::class, 'store'])->name('categories.store');
            Route::post('/categorias/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::post('/categorias/{category}/apagar', [CategoryController::class, 'destroy'])->name('categories.destroy');
        });

        // Pedidos e clientes (fatia 5)
        Route::middleware('commerce.can:commerce.orders.manage')->group(function () {
            Route::get('/pedidos', [OrderController::class, 'index'])->name('orders');
            Route::get('/pedidos/exportar', [OrderController::class, 'export'])->name('orders.export');
            Route::get('/pedidos/novo', [OrderController::class, 'create'])->name('orders.create');
            Route::post('/pedidos', [OrderController::class, 'store'])->middleware('throttle:60,1')->name('orders.store');
            Route::get('/entregadores', [StoreCourierController::class, 'index'])->name('couriers');
            Route::get('/estao-procurando', [StoreCityRequestController::class, 'index'])->name('city-requests');
            Route::post('/estao-procurando/{cityRequest}', [StoreCityRequestController::class, 'answer'])->middleware('throttle:30,1,procurando')->name('city-requests.answer');
            Route::post('/pedidos/{order}/entregador', [StoreCourierController::class, 'call'])->middleware('throttle:30,1')->name('orders.courier');
            Route::get('/devolucoes', [OrderReturnController::class, 'index'])->name('returns');
            Route::get('/pedidos/{order}', [OrderController::class, 'show'])->name('orders.show');
            Route::post('/pedidos/{order}/editar', [OrderController::class, 'update'])->name('orders.update');
            Route::post('/pedidos/{order}/trocar', [OrderController::class, 'exchange'])->name('orders.exchange');
            Route::post('/pedidos/{order}/pago', [OrderController::class, 'pay'])->name('orders.pay');
            Route::post('/pedidos/{order}/andamento', [OrderController::class, 'advance'])->name('orders.advance');
            Route::post('/pedidos/{order}/nota', [FiscalController::class, 'store'])->middleware('throttle:30,1')->name('orders.fiscal');
            Route::get('/pedidos/{order}/nota/{document}/xml', [FiscalController::class, 'download'])->name('orders.fiscal.xml');
            Route::post('/pedidos/{order}/nota/{document}/apagar', [FiscalController::class, 'destroy'])->name('orders.fiscal.destroy');
            Route::post('/pedidos/{order}/nota/emitir', [FiscalController::class, 'emit'])->middleware('throttle:30,1')->name('orders.fiscal.emit');
            Route::post('/pedidos/{order}/nota/{document}/consultar', [FiscalController::class, 'refresh'])->middleware('throttle:30,1')->name('orders.fiscal.refresh');
            Route::post('/pedidos/{order}/nota/{document}/enviar-canal', [FiscalController::class, 'sendToChannel'])->middleware('throttle:30,1')->name('orders.fiscal.send');
            Route::post('/pedidos/{order}/dados-nota', [FiscalController::class, 'buyerData'])->name('orders.fiscal.buyer');
            Route::post('/expedicao/notas', [FiscalController::class, 'emitMany'])->middleware('throttle:10,1')->name('fulfillment.invoices');
            Route::get('/expedicao', [FulfillmentController::class, 'index'])->name('fulfillment');
            Route::post('/expedicao/separar', [FulfillmentController::class, 'pick'])->name('fulfillment.pick');
            Route::get('/expedicao/lista', [FulfillmentController::class, 'picking'])->name('fulfillment.picking');
            Route::get('/expedicao/etiquetas', [FulfillmentController::class, 'labels'])->name('fulfillment.labels');
            Route::get('/expedicao/etiquetas/canal/{connection}', [FulfillmentController::class, 'channelLabels'])->middleware('throttle:30,1')->name('fulfillment.labels.channel');
            Route::post('/expedicao/despachar', [FulfillmentController::class, 'ship'])->name('fulfillment.ship');
            Route::get('/expedicao/{order}/conferir', [FulfillmentController::class, 'check'])->name('fulfillment.check');
            Route::post('/expedicao/{order}/conferir', [FulfillmentController::class, 'confirmCheck'])->name('fulfillment.check.confirm');
            Route::get('/clientes', [CustomerController::class, 'index'])->name('customers');
            Route::post('/clientes', [CustomerController::class, 'store'])->name('customers.store');
            Route::get('/clientes/{customer}', [CustomerController::class, 'show'])->name('customers.show');
            Route::post('/clientes/{customer}', [CustomerController::class, 'update'])->name('customers.update');
            Route::post('/clientes/{customer}/apagar-dados', [CustomerController::class, 'erase'])->middleware(['commerce.can:commerce.orders.cancel', 'throttle:20,1'])->name('customers.erase');
        });
        Route::middleware(['commerce.can:commerce.orders.cancel', 'throttle:30,1,devolucao-loja'])->group(function () {
            Route::post('/pedidos/{order}/devolver', [OrderReturnController::class, 'store'])->name('orders.return');
            Route::post('/devolucoes/{return}/encerrar', [OrderReturnController::class, 'refuse'])->name('returns.refuse');
            Route::post('/devolucoes/{return}/desfazer', [OrderReturnController::class, 'undo'])->name('returns.undo');
        });
        Route::post('/pedidos/{order}/cancelar', [OrderController::class, 'cancel'])->middleware('commerce.can:commerce.orders.cancel')->name('orders.cancel');
        Route::post('/pedidos/{order}/nota/{document}/cancelar', [FiscalController::class, 'cancel'])->middleware(['commerce.can:commerce.orders.cancel', 'throttle:10,1'])->name('orders.fiscal.cancel');
        Route::middleware('commerce.can:commerce.store.manage')->group(function () {
            Route::get('/nota-fiscal', [FiscalSettingsController::class, 'show'])->name('fiscal.settings');
            Route::post('/nota-fiscal', [FiscalSettingsController::class, 'update'])->name('fiscal.settings.update');
        });

        // Marketplaces e anúncios (fatia 7)
        // Financeiro (a receber, a pagar, fluxo) e WhatsApp da loja (cobranças e lembretes).
        Route::middleware('commerce.can:commerce.finance.manage')->group(function () {
            Route::get('/financeiro', [FinanceController::class, 'index'])->name('finance');
            Route::post('/financeiro/receber', [FinanceController::class, 'storeReceivable'])->name('finance.receivables.store');
            Route::get('/financeiro/receber/{receivable}', [FinanceController::class, 'showReceivable'])->name('finance.receivables.show');
            Route::post('/financeiro/receber/{receivable}', [FinanceController::class, 'updateReceivable'])->name('finance.receivables.update');
            Route::post('/financeiro/receber/{receivable}/baixa', [FinanceController::class, 'receive'])->name('finance.receivables.receive');
            Route::post('/financeiro/receber/{receivable}/reabrir', [FinanceController::class, 'reopenReceivable'])->name('finance.receivables.reopen');
            Route::post('/financeiro/receber/{receivable}/cancelar', [FinanceController::class, 'cancelReceivable'])->name('finance.receivables.cancel');
            Route::post('/financeiro/pagar', [FinanceController::class, 'storePayable'])->name('finance.payables.store');
            Route::post('/financeiro/pagar/{payable}', [FinanceController::class, 'updatePayable'])->name('finance.payables.update');
            Route::post('/financeiro/pagar/{payable}/baixa', [FinanceController::class, 'pay'])->name('finance.payables.pay');
            Route::post('/financeiro/pagar/{payable}/reabrir', [FinanceController::class, 'reopenPayable'])->name('finance.payables.reopen');
            Route::post('/financeiro/pagar/{payable}/cancelar', [FinanceController::class, 'cancelPayable'])->name('finance.payables.cancel');
            Route::post('/financeiro/receber/{receivable}/cobrar', [WhatsAppController::class, 'charge'])->middleware('throttle:30,1')->name('finance.receivables.charge');
            Route::get('/whatsapp', [WhatsAppController::class, 'show'])->name('whatsapp');
            Route::post('/whatsapp/conectar', [WhatsAppController::class, 'connect'])->middleware('throttle:10,1')->name('whatsapp.connect');
            Route::get('/whatsapp/situacao', [WhatsAppController::class, 'status'])->middleware('throttle:60,1')->name('whatsapp.status');
            Route::post('/whatsapp/desconectar', [WhatsAppController::class, 'disconnect'])->name('whatsapp.disconnect');
            Route::post('/whatsapp/preferencias', [WhatsAppController::class, 'settings'])->name('whatsapp.settings');
        });

        Route::middleware('commerce.can:commerce.channels.manage')->group(function () {
            Route::get('/canais', [ChannelController::class, 'index'])->name('channels');
            Route::post('/canais/{channel}/conectar', [ChannelController::class, 'connect'])->middleware('throttle:10,1')->name('channels.connect');
            Route::get('/canais/{channel}/retorno', [ChannelController::class, 'callback'])->middleware('throttle:10,1')->name('channels.callback');
            Route::post('/canais/conexoes/{connection}/desconectar', [ChannelController::class, 'disconnect'])->name('channels.disconnect');
            Route::post('/canais/conexoes/{connection}/estoque', [ChannelController::class, 'stockRules'])->name('channels.stock');
            Route::post('/canais/conexoes/{connection}/trazer-anuncios', [ListingImportController::class, 'start'])->middleware('throttle:6,1')->name('channels.import');
            Route::get('/anuncios/para-ligar', [ListingImportController::class, 'index'])->name('listings.imports');
            Route::post('/anuncios/para-ligar/{import}/ligar', [ListingImportController::class, 'link'])->name('listings.imports.link');
            Route::post('/anuncios/para-ligar/{import}/criar-produto', [ListingImportController::class, 'create'])->middleware('commerce.can:commerce.catalog.manage')->name('listings.imports.create');
            Route::post('/anuncios/para-ligar/{import}/ignorar', [ListingImportController::class, 'ignore'])->name('listings.imports.ignore');
            Route::get('/perguntas', [QuestionController::class, 'index'])->name('questions');
            Route::post('/perguntas/buscar', [QuestionController::class, 'refresh'])->middleware('throttle:6,1')->name('questions.refresh');
            Route::post('/perguntas/{question}/responder', [QuestionController::class, 'answer'])->middleware('throttle:60,1')->name('questions.answer');
            Route::get('/anuncios', [ListingController::class, 'index'])->name('listings');
            Route::get('/anuncios/novo', [ListingController::class, 'create'])->name('listings.create');
            Route::post('/anuncios', [ListingController::class, 'store'])->name('listings.store');
            Route::get('/anuncios/{listing}', [ListingController::class, 'edit'])->name('listings.edit');
            Route::post('/anuncios/{listing}', [ListingController::class, 'update'])->name('listings.update');
            Route::post('/anuncios/{listing}/publicar', [ListingController::class, 'publish'])->middleware('throttle:30,1')->name('listings.publish');
            Route::post('/anuncios/{listing}/apagar', [ListingController::class, 'destroy'])->name('listings.destroy');
            Route::post('/anuncios/{listing}/pausar', [ListingController::class, 'pause'])->name('listings.pause');
        });

        // Estoque (fatia 4)
        Route::middleware('commerce.can:commerce.stock.view')->group(function () {
            Route::get('/estoque', [StockController::class, 'index'])->name('stock');
            Route::get('/estoque/{variant}', [StockController::class, 'show'])->name('stock.show');
        });
        Route::middleware('commerce.can:commerce.stock.adjust')->group(function () {
            Route::post('/estoque/entrada', [StockController::class, 'receive'])->name('stock.receive');
            Route::get('/remessas', [SupplyController::class, 'index'])->name('supply');
            Route::post('/remessas', [SupplyController::class, 'import'])->middleware('throttle:20,1')->name('supply.import');
            Route::get('/remessas/{batch}', [SupplyController::class, 'show'])->name('supply.show');
            Route::post('/remessas/{batch}/lancar', [SupplyController::class, 'confirm'])->name('supply.confirm');
            Route::post('/remessas/{batch}/acerto', [SupplyController::class, 'settle'])->name('supply.settle');
            Route::post('/remessas/{batch}/descartar', [SupplyController::class, 'destroy'])->name('supply.destroy');
            Route::post('/estoque/{variant}/ajuste', [StockController::class, 'adjust'])->name('stock.adjust');
            Route::post('/estoque/{variant}/minimo', [StockController::class, 'minimum'])->name('stock.minimum');
        });

        Route::get('/equipe', [TeamController::class, 'index'])->middleware('commerce.can:commerce.team.view')->name('team');
        Route::middleware('commerce.can:commerce.team.manage')->group(function () {
            Route::post('/equipe/convites', [TeamController::class, 'invite'])->middleware('throttle:20,1')->name('team.invite');
            Route::post('/equipe/convites/{invitation}/cancelar', [TeamController::class, 'cancelInvitation'])->name('team.invitations.cancel');
            Route::post('/equipe/{membership}/papel', [TeamController::class, 'changeRole'])->name('team.role');
            Route::post('/equipe/{membership}/suspender', [TeamController::class, 'suspend'])->name('team.suspend');
            Route::post('/equipe/{membership}/remover', [TeamController::class, 'remove'])->name('team.remove');
        });
    });
});

// Commerce da Cidade: catálogo público com as lojas de cada cidade e a sacola que junta os carrinhos delas.
// O 3º valor do throttle separa os contadores: sem ele, navegar gastaria o limite de fechar a compra.
Route::prefix('cidade')->middleware('throttle:120,1,cidade')->name('city.')->group(function () {
    Route::get('/', [CityController::class, 'index'])->name('index');
    Route::post('/perto', [CityPlaceController::class, 'store'])->middleware('throttle:30,1,perto')->name('place');
    Route::post('/perto/esquecer', [CityPlaceController::class, 'forget'])->name('place.forget');
    Route::get('/para-lojistas', [CityController::class, 'merchants'])->name('merchants');
    Route::get('/como-funciona', [CityController::class, 'how'])->name('how');
    Route::get('/privacidade', [CityController::class, 'privacy'])->name('privacy');
    // Entregadores: cadastro aberto; mudar e apagar só pelo link assinado.
    Route::get('/entregador', [CourierController::class, 'create'])->name('courier.create');
    Route::post('/entregador', [CourierController::class, 'store'])->middleware('throttle:5,1,entregador')->name('courier.store');
    Route::middleware('signed')->group(function () {
        Route::get('/entregador/{courier}', [CourierController::class, 'edit'])->name('courier.edit');
        Route::post('/entregador/{courier}', [CourierController::class, 'update'])->middleware('throttle:20,1,entregador-editar')->name('courier.update');
        Route::post('/entregador/{courier}/apagar', [CourierController::class, 'destroy'])->name('courier.destroy');
        Route::get('/procura/{cityRequest}', [CityRequestController::class, 'manage'])->name('request.manage');
        Route::post('/procura/{cityRequest}/apagar', [CityRequestController::class, 'destroy'])->name('request.destroy');
    });
    Route::prefix('{city}')->where(['city' => '[a-z0-9-]+-[a-z]{2}'])->group(function () {
        Route::get('/', [CityController::class, 'show'])->name('show');
        Route::get('/entregadores', [CourierController::class, 'index'])->name('couriers');
        Route::get('/procuro', [CityRequestController::class, 'create'])->name('request');
        Route::post('/procuro', [CityRequestController::class, 'store'])->middleware('throttle:5,1,procuro')->name('request.store');
        Route::get('/sacola', [CityBagController::class, 'show'])->name('bag');
        Route::post('/sacola', [CityBagController::class, 'place'])->middleware('throttle:10,1,sacola')->block(15, 15)->name('bag.place');
        Route::post('/sacola/quantidades', [CityBagController::class, 'update'])->middleware('throttle:60,1,sacola-itens')->name('bag.update');
        Route::get('/pedidos', [CityBagController::class, 'orders'])->name('orders');
    });
});

// Loja própria pública (fatia 6): ecommerce.foxy.net.br/{slug}. Por último, para não engolir os outros endereços.
Route::get('/{slug}/r/{token}', [ResellerPortalController::class, 'show'])->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{20,40}'])
    ->middleware(['commerce.public:portal', 'throttle:60,1'])->name('storefront.portal');
Route::prefix('{slug}')->where(['slug' => '[a-z0-9-]+'])->middleware('commerce.public')->name('storefront.')->group(function () {
    Route::get('/', [StorefrontController::class, 'home'])->name('home');
    Route::get('/p/{product}', [StorefrontController::class, 'product'])->name('product');
    Route::get('/p/{product}/whatsapp', [StorefrontController::class, 'ask'])->middleware('throttle:60,1')->name('ask');
    Route::get('/s/{token}', [StorefrontController::class, 'selection'])->where('token', '[A-Za-z0-9]{20,40}')->middleware('throttle:60,1')->name('selection');
    Route::get('/carrinho', [StorefrontController::class, 'cart'])->name('cart');
    Route::post('/carrinho', [StorefrontController::class, 'add'])->middleware('throttle:60,1')->name('cart.add');
    Route::post('/carrinho/atualizar', [StorefrontController::class, 'update'])->middleware('throttle:60,1')->name('cart.update');
    Route::get('/privacidade', [StorefrontController::class, 'privacy'])->name('privacy');
    Route::get('/finalizar', [StorefrontController::class, 'checkout'])->name('checkout');
    Route::post('/finalizar', [StorefrontController::class, 'place'])->middleware('throttle:10,1,finalizar')->block(15, 15)->name('place');
    Route::get('/pedido/{order}', [StorefrontController::class, 'order'])->middleware('signed')->name('order');
    Route::post('/pedido/{order}/avaliar', [StorefrontController::class, 'review'])->middleware(['signed', 'throttle:10,1,avaliar'])->name('review');
    Route::post('/pedido/{order}/cancelar', [StorefrontController::class, 'cancelOrder'])->middleware(['signed', 'throttle:10,1,cancelar'])->name('order.cancel');
    Route::post('/pedido/{order}/devolver', [StorefrontController::class, 'requestReturn'])->middleware(['signed', 'throttle:10,1,devolver'])->name('order.return');
});
