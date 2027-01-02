<?php

namespace Modules\PlatformHq;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The server of a customer calls us, and never the other way round. The answer is a signed release or nothing. */
class CareController
{
    public function __construct(private readonly Customers $customers, private readonly Releases $releases) {}

    public function begin(Request $request): JsonResponse
    {
        $token = $this->customers->begin((string) $request->input('code'));

        return $token === null ? new JsonResponse(['message' => 'This code was used already, or is older than seven days.'], 410) : new JsonResponse(['token' => $token]);
    }

    public function hello(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->attributes->get('customer');
        $rules = [
            'version' => 'required|string|max:20', 'number' => 'required|integer|min:0', 'build' => 'required|string|max:60', 'go' => ['required', Rule::in(['now', 'window', 'hold', 'later'])], 'hold' => 'present|nullable|date_format:Y-m-d',
            'modules' => 'present|array|max:200', 'modules.*' => ['string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'checks' => 'present|array|max:20', 'checks.*' => 'array:key,ok', 'checks.*.key' => 'required|string|max:20|regex:/^[a-z]+$/', 'checks.*.ok' => 'required|boolean',
            'backup' => 'present|nullable|array:at,mb,elsewhere', 'backup.at' => 'required_with:backup|date', 'backup.mb' => 'required_with:backup|integer|min:0', 'backup.elsewhere' => 'required_with:backup|boolean',
            'practice' => 'present|nullable|array:at,seconds,ok', 'practice.at' => 'required_with:practice|date', 'practice.seconds' => 'required_with:practice|integer|min:0', 'practice.ok' => 'required_with:practice|boolean',
            'free_gb' => 'present|nullable|integer|min:0',
            'last' => 'present|nullable|array:number,result,why,at', 'last.number' => 'required_with:last|integer|min:0', 'last.result' => ['required_with:last', Rule::in(['done', 'back', 'refused'])], 'last.why' => ['nullable', Rule::in(array_keys(Install::WHY))], 'last.at' => 'required_with:last|date',
        ];
        // Anything else is refused and not only left out, so that nobody ever sends us more by mistake.
        $more = array_diff(array_keys($request->all()), array_keys($rules));
        $check = Validator::make($request->all(), $rules);
        if ($more !== [] || $check->fails()) {
            return new JsonResponse(['message' => $more !== [] ? 'We do not want to know: '.implode(', ', $more) : $check->errors()->first()], 422);
        }
        $this->customers->hello($customer, $check->validated());
        $release = $this->releases->for($customer);

        return new JsonResponse(['release' => $release === null ? null : ['number' => $release->number, 'manifest' => $release->manifest, 'signatures' => $release->signatures]]);
    }

    public function file(Request $request, int $number, string $name): Response
    {
        /** @var Customer $customer */
        $customer = $request->attributes->get('customer');
        $release = $this->releases->for($customer);
        abort_unless($release !== null && $release->number === $number && isset($release->files[$name]), 404);

        return new Response((string) base64_decode($release->files[$name], true), 200, ['Content-Type' => 'application/octet-stream']);
    }
}
