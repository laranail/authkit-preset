<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\Config\Repository;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns the redirect a preset form answers with into JSON for the bundled script.
 *
 * The controllers are untouched, so a form behaves the same with and without JavaScript: the same
 * validation, throttling, CSRF check and redirect target. Only the envelope differs, and only for
 * a request that asks for it by header while `ajax` is on.
 */
class AnswerAjaxWithJson
{
    public const string HEADER = 'X-AuthKit-Ajax';

    public function __construct(private readonly Repository $config) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->config->get('laranail.authkit-preset.ajax.enabled', false)
            || $request->isMethodSafe()
            || $request->headers->get(self::HEADER) !== '1'
            || ! $response instanceof RedirectResponse) {
            return $response;
        }

        $errors = $this->newErrors($request);

        if ($errors !== []) {
            // Read here and now, so the next page does not show them a second time.
            $request->session()->forget(['errors', '_old_input']);

            return $this->json(['message' => reset($errors)[0], 'errors' => $errors], 422, $response);
        }

        return $this->json(['redirect' => $response->getTargetUrl()], 200, $response);
    }

    /**
     * The errors this request flashed, not ones still waiting from the request before.
     *
     * @return array<string, list<string>>
     */
    private function newErrors(Request $request): array
    {
        if (! $request->hasSession() || ! in_array('errors', (array) $request->session()->get('_flash.new', []), true)) {
            return [];
        }

        $bags = $request->session()->get('errors');

        if (! $bags instanceof ViewErrorBag) {
            return [];
        }

        $errors = [];

        foreach ($bags->getBags() as $bag) {
            foreach ($bag->getMessages() as $field => $messages) {
                $errors[$field] = array_values([...($errors[$field] ?? []), ...$messages]);
            }
        }

        return $errors;
    }

    /** @param array<string, mixed> $body */
    private function json(array $body, int $status, RedirectResponse $from): JsonResponse
    {
        $json = new JsonResponse($body, $status);

        foreach ($from->headers->getCookies() as $cookie) {
            $json->headers->setCookie($cookie);
        }

        $json->headers->set('Cache-Control', 'no-store, private');
        $json->headers->set('Vary', self::HEADER);

        return $json;
    }
}
