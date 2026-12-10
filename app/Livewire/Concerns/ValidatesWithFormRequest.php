<?php

namespace App\Livewire\Concerns;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;

/**
 * Runs an existing Form Request against a Livewire component's data, so a modal form keeps
 * exactly the rules, messages, prepareForValidation() and authorize() of the classic page:
 * one source of truth. A failure throws ValidationException (Livewire shows the errors under
 * the fields) or AuthorizationException (403).
 */
trait ValidatesWithFormRequest
{
    /**
     * @param  class-string<FormRequest>  $requestClass
     * @param  array<string, mixed>  $data  the submitted fields
     * @param  array<string, mixed>  $routeParameters  what $this->route('…') returns inside the request
     * @return array<string, mixed> the validated data
     */
    protected function validateWithFormRequest(string $requestClass, array $data, array $routeParameters = []): array
    {
        // Livewire re-applies the page's auth middleware to its requests; this is the second lock,
        // so no modal form can ever save for a guest.
        abort_unless(auth()->check(), 403);

        // Like Livewire's own validate(): clear errors from an earlier attempt before checking again.
        $this->resetErrorBag();

        /** @var FormRequest $request */
        $request = $requestClass::create('/', 'POST', $data);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => auth()->user());

        $route = new Route(['POST'], '/', []);
        $route->bind($request);

        foreach ($routeParameters as $name => $value) {
            $route->setParameter($name, $value);
        }

        $request->setRouteResolver(fn () => $route);
        $request->validateResolved();

        return $request->validated();
    }
}
