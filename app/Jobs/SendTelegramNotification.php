<?php

namespace App\Jobs;

use ApiResponse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendTelegramNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $type;
    protected $data;
    protected $token;

    /**
     * Create a new job instance.
     * $token opsional: token API pengirim. Jika kosong memakai token di session (perilaku lama).
     */
    public function __construct($type, $data, $token = null)
    {
        $this->type = $type;
        $this->data = $data;
        $this->token = $token;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if ($this->type == 'message') {
            ApiResponse::post('/api/send-message', $this->data, $this->token);
        } elseif ($this->type == 'photo') {
            ApiResponse::post('/api/send-photo', $this->data, $this->token);
        }
    }
}
