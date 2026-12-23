<?php

namespace App\Commerce\Stores;

use App\Commerce\Catalog\Product;
use App\Commerce\Orders\Order;

/** O que falta para a loja vender: a mesma lista no Painel (loja nova) e em Loja própria. Roda no contexto da loja. */
class SetupGuide
{
    /** @return array<int, array{label: string, done: bool, hint: string, url: string, optional: bool}> */
    public static function steps(Store $store): array
    {
        $products = Product::where('status', 'active')->count();
        $withPhoto = Product::where('status', 'active')->whereHas('images')->count();
        $settings = route('commerce.store.settings');
        $step = fn (string $label, bool $done, string $hint, string $url, bool $optional = false) => compact('label', 'done', 'hint', 'url', 'optional');

        return array_values(array_filter([
            $step('Produtos com foto', $products > 0 && $withPhoto === $products, match (true) {
                $products === 0 => 'Cadastre o primeiro. Pode ser foto do celular.',
                default => ($products - $withPhoto).' de '.$products.' ainda sem foto. Produto com foto vende mais.',
            }, $products === 0 ? route('commerce.products.phone') : route('commerce.products')),
            $step('WhatsApp da loja', filled($store->whatsapp), 'É por ele que o cliente fala com você.', $settings.'#contato'),
            $store->isCatalog() ? null : $step('Pix para receber', $store->pixReady(), 'O dinheiro cai direto na sua conta.', $settings.'#pix'),
            $store->isCatalog() ? null : $step('Entrega ou retirada', $store->deliveryOptions() !== [], 'Diga onde entrega e quanto cobra.', $settings.'#entrega'),
            $step('Quem vende', $store->isIdentified(), 'Nome, CNPJ ou CPF e endereço. A lei pede.', $settings.'#quem-vende'),
            $step('Loja publicada', $store->isPublished(), 'Toque em "Publicar loja".', $settings),
            $step('Commerce da Cidade', $store->inCity(), match ($store->city_status) {
                'pending' => 'Pedido enviado. A Foxy está conferindo.',
                'refused' => 'A Foxy pediu um ajuste.',
                default => 'Apareça junto com as outras lojas daqui.',
            }, $settings.'#cidade', true),
            $store->city_status === null ? null : $step('Lugar no mapa', $store->latitude !== null, 'Sem isso, a loja não aparece em "Perto de mim".', $settings.'#cidade', true),
        ]));
    }

    /** No Painel, só para quem está começando: loja que já vende por outros canais não precisa ver isto todo dia. */
    public static function forDashboard(Store $store): array
    {
        if ($store->isPublished() || Order::query()->exists()) {
            return [];
        }

        return self::steps($store);
    }
}
