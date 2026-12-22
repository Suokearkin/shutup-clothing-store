<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class Subscriber extends Model
{
    /**
     * Permanent signed link for the footer of any newsletter email. It has no
     * expiry on purpose: an unsubscribe link must keep working.
     */
    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('newsletter.unsubscribe', ['subscriber' => $this->id]);
    }


    protected $fillable = ['email', 'source'];
}
