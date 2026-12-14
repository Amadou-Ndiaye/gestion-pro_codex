<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ClientResource;
use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $clients = Client::query()
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $like = "%{$search}%";
                    $query->where('name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('company', 'like', $like)
                        ->orWhere('code', 'like', $like);
                });
            })
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();

        return ClientResource::collection($clients);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $client = Client::query()->create([...$data, 'code' => $this->generateCode()]);

        return ClientResource::make($client)->response()->setStatusCode(201);
    }

    public function show(Client $client): ClientResource
    {
        return ClientResource::make($client);
    }

    public function update(Request $request, Client $client): ClientResource
    {
        $data = $request->validate($this->rules($client));
        $client->fill($data)->save();

        return ClientResource::make($client->refresh());
    }

    public function destroy(Client $client): JsonResponse
    {
        $client->delete();

        return response()->json(status: 204);
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(?Client $client = null): array
    {
        $required = $client ? 'sometimes' : 'required';
        $uniqueEmail = Rule::unique('clients', 'email');
        if ($client) {
            $uniqueEmail->ignore($client->id);
        }

        return [
            'name' => [$required, 'required', 'string', 'max:255'],
            'phone' => [$required, 'required', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', $uniqueEmail],
            'address' => [$required, 'required', 'string', 'max:255'],
            'company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }

    private function generateCode(): string
    {
        do {
            $code = 'CLI-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (Client::query()->where('code', $code)->exists());

        return $code;
    }
}
