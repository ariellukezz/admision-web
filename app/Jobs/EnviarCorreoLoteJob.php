<?php

namespace App\Jobs;

use App\Mail\MensajeCorreo;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

class EnviarCorreoLoteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 120;

    public function __construct(
        public array $ids,
        public array $emails,
        public string $programa,
        public string $puerta
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        if ($this->emails === []) {
            DB::table('enviar_correos')->whereIn('id', $this->ids)
                ->where('enviado', 2)->update(['enviado' => 0]);
            return;
        }

        Mail::mailer('smtp9')
            ->to(config('mail.from.address'))
            ->bcc($this->emails)
            ->send(new MensajeCorreo('', '', $this->programa, $this->puerta));

        DB::table('enviar_correos')->whereIn('id', $this->ids)
            ->where('enviado', 2)->update(['enviado' => 1]);
    }

    public function failed(Throwable $exception): void
    {
        DB::table('enviar_correos')->whereIn('id', $this->ids)
            ->where('enviado', 2)->update(['enviado' => 0]);
    }
}
