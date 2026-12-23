<?php

use Illuminate\Support\Facades\Schedule;

// Retenção de 30 dias das conversas da Foxy AI (decisão B5). Exige o cron do `schedule:run` no servidor.
Schedule::command('foxy:ai:purge-conversations')->dailyAt('03:00');

// Promoções de IA do Foxy Admin (docs/08): entrega as do mês (as mensais renovam no dia 1º).
Schedule::command('foxy:promocoes:aplicar')->dailyAt('06:00');

// Comunicados do Foxy Admin (docs/08, fase 2): uma leva por minuto (e-mail e WhatsApp com pausa).
Schedule::command('foxy:comunicados:enviar')->everyMinute()->withoutOverlapping(10);

// Foxy Commerce (docs/09): ações do Foxy Admin nas lojas e situação das contas (o teste vence sozinho).
Schedule::command('commerce:comandos')->everyMinute()->withoutOverlapping(10);
Schedule::command('commerce:contas')->hourly();
Schedule::command('commerce:reservas')->everyFifteenMinutes()->withoutOverlapping(10);
Schedule::command('commerce:lembretes')->hourlyAt(5)->withoutOverlapping(55);
Schedule::command('commerce:canais')->everyTenMinutes()->withoutOverlapping(15);
Schedule::call(fn () => \App\Commerce\City\CityRequest::prune())->dailyAt('03:20')->name('commerce-city-requests-prune');
Schedule::command('commerce:notas')->everyTwoMinutes()->withoutOverlapping(10);

// Foxy Finanças (docs/12): carteiras no Foxy Admin (contagens e última atividade).
Schedule::command('financas:contas')->hourlyAt(20);
// No cartão, a cobrança prevista para o dia vira feita sozinha (assinatura, compra agendada).
Schedule::command('financas:cartoes')->dailyAt('00:10');
// Conquistas: fecha o mês que acabou (pontos e desafios) e confere as conquistas de cada carteira.
Schedule::command('financas:conquistas')->dailyAt('06:30')->withoutOverlapping(60);
// Domingo: como estão os desafios do mês, pelo WhatsApp, para quem ligou o lembrete.
Schedule::command('financas:desafios-whatsapp')->weeklyOn(0, '18:00')->withoutOverlapping(60);
// Domingo de manhã: o resumo da semana pelo WhatsApp, para quem ligou em Meu perfil (sem IA).
Schedule::command('financas:resumo-semanal')->weeklyOn(0, '09:00')->withoutOverlapping(60);
// WhatsApp de entrada: o id das mensagens recebidas (contra repetição) some depois de 7 dias.
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('platform_inbound_messages')->where('received_at', '<', now()->subDays(7))->delete())->dailyAt('03:15')->name('whatsapp-inbound-prune');

// Cópia de segurança diária e rotina de saúde (avisa a equipe por e-mail; quadro no painel do Foxy Admin).
Schedule::command('foxy:backup')->dailyAt('03:30')->withoutOverlapping(120);
Schedule::command('foxy:saude')->everyTenMinutes()->withoutOverlapping(10);
// Métricas do Foxy Admin: fechamento do dia de cada produto (a última gravação do dia fica).
Schedule::command('foxy:metricas')->hourlyAt(55);
Schedule::command('queue:prune-failed --hours=720')->weekly();

// Fila (decisão F5): um worker por minuto que sai quando a fila esvazia. Publicação de anúncios e envio de
// estoque aos marketplaces passam por aqui. Serviço systemd dedicado quando o volume pedir.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3')->everyMinute()->withoutOverlapping(2);
