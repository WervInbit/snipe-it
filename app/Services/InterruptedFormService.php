<?php

namespace App\Services;

use App\Support\SameOriginRedirect;
use Illuminate\Http\Request;

/**
 * Keeps what was filled in when a form arrives after the login ran out, and
 * puts it back once, when that same page is opened after signing in.
 */
class InterruptedFormService
{
    private const SESSION_KEY = 'interrupted_form';

    private const MAX_BYTES = 64 * 1024;

    private const KEEP_MINUTES = 30;

    /** Fields that are never kept. */
    private const NEVER_KEEP = '/^_method$|token|secret|password|passwd|pword|wachtwoord/i';

    /**
     * The page the form was on. Null when it was not a page of this application.
     */
    public function pageOf(Request $request): ?string
    {
        return SameOriginRedirect::sanitize($request->headers->get('referer'));
    }

    /**
     * What was filled in, without files and secrets.
     *
     * @return array<string, mixed>
     */
    public function input(Request $request): array
    {
        return $this->withoutSecrets($request->request->all());
    }

    /**
     * @return bool Whether there was something that could be kept.
     */
    public function keep(Request $request, string $page): bool
    {
        $input = $this->input($request);

        if ($input === [] || strlen(serialize($input)) > self::MAX_BYTES) {
            $this->forget($request);

            return false;
        }

        $request->session()->put(self::SESSION_KEY, [
            'page' => $this->address(Request::create($page)),
            'input' => $input,
            'until' => now()->addMinutes(self::KEEP_MINUTES)->getTimestamp(),
        ]);

        return true;
    }

    /**
     * @return bool Whether this page gets back what was filled in on it.
     */
    public function refill(Request $request): bool
    {
        $form = $request->session()->get(self::SESSION_KEY);

        if (! is_array($form) || $form['page'] != $this->address($request)) {
            return false;
        }

        $this->forget($request);

        if ($form['until'] < now()->getTimestamp()) {
            return false;
        }

        $request->session()->now('_old_input', $form['input']);

        return true;
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    /**
     * @return array{path: string, query: array<string, mixed>}
     */
    private function address(Request $request): array
    {
        return [
            'path' => $request->getBaseUrl().$request->getPathInfo(),
            'query' => $request->query->all(),
        ];
    }

    /**
     * @param array<int|string, mixed> $input
     * @return array<int|string, mixed>
     */
    private function withoutSecrets(array $input): array
    {
        $kept = [];

        foreach ($input as $name => $value) {
            if (preg_match(self::NEVER_KEEP, (string) $name) !== 1) {
                $kept[$name] = is_array($value) ? $this->withoutSecrets($value) : $value;
            }
        }

        return $kept;
    }
}
