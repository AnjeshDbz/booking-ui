<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'business_name',
        'business_email',
        'business_phone',
        'currency_symbol',
        'opening_time',
        'closing_time',
        'payment_enabled',
        'razorpay_key_id',
        'razorpay_key_secret',
        'razorpay_webhook_secret',
        'mail_enabled',
        'mail_host',
        'mail_port',
        'mail_encryption',
        'mail_username',
        'mail_password',
        'mail_from_address',
        'mail_from_name',
    ];

    protected $hidden = ['razorpay_key_secret', 'razorpay_webhook_secret', 'mail_password'];

    protected function casts(): array
    {
        return [
            'payment_enabled' => 'boolean',
            'razorpay_key_secret' => 'encrypted',
            'razorpay_webhook_secret' => 'encrypted',
            'mail_enabled' => 'boolean',
            'mail_port' => 'integer',
            'mail_password' => 'encrypted',
        ];
    }
}
