<?php

namespace App\Support;

use App\Models\BotKnowledge;
use Illuminate\Support\Collection;

/** An assistant answer: plain text + setting guides to deliver verbatim after it. */
class AiReply
{
    /**
     * @param  Collection<int, BotKnowledge>  $guides
     * @param  list<array{ru: string, uz: string, model: ?string}>  $requests  settings asked for that have no guide yet
     * @param  array{summary: string, model: ?string}|null  $lead  purchase intent → a lead for the sellers
     */
    public function __construct(public string $text, public Collection $guides, public array $requests = [], public ?array $lead = null) {}
}
