<?php

namespace App\Commerce\Channels;

/**
 * Canal com perguntas de compradores nos anúncios. Opcional no conector.
 * Pergunta = ['id', 'item_id', 'text', 'status' (open|answered|closed), 'asked_at' (?string), 'answer' (?string)].
 */
interface AnswersQuestions
{
    /** Uma pergunta pelo recurso do aviso (ex.: /questions/123). Erro do canal: ChannelError. */
    public function fetchQuestion(ChannelConnection $connection, string $resource): array;

    /** Perguntas ainda sem resposta (até 50). */
    public function openQuestions(ChannelConnection $connection): array;

    public function answerQuestion(ChannelConnection $connection, string $questionId, string $text): void;
}
