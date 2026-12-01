<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Bruce proativo: analisa todos os clientes 1x por dia as 08:30
        // e emite alertas (com dedup interno para nao repetir enquanto o
        // alerta anterior nao for dispensado pelo gestor).
        $schedule->command('bruce:proactive-alerts')
                 ->dailyAt('08:30')
                 ->withoutOverlapping()
                 ->onOneServer();

        // Lembretes WhatsApp de agendamentos: roda a cada 15min, envia
        // N horas antes conforme config de cada cliente (default 2h).
        $schedule->command('appointments:send-reminders')
                 ->everyFifteenMinutes()
                 ->withoutOverlapping()
                 ->onOneServer();

        // Publicação automática de posts agendados nas Redes Sociais (Facebook & Instagram)
        $schedule->command('posts:publish')
                 ->everyMinute()
                 ->withoutOverlapping()
                 ->onOneServer();

        // Radar de Licitações: coleta no PNCP + cruzamento com o perfil de
        // cada cliente, 3x ao dia (horário de Brasília).
        $schedule->command('licitacoes:sync')
                 ->cron('10 7,12,17 * * *')
                 ->timezone('America/Sao_Paulo')
                 ->withoutOverlapping(120)
                 ->onOneServer()
                 ->runInBackground();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
