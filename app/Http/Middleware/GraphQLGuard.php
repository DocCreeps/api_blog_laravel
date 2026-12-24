<?php

namespace App\Http\Middleware;

use Closure;
use GraphQL\Error\SyntaxError;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\Parser;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bloque les requêtes groupées et l'abus d'alias (contournement du rate limit). */
class GraphQLGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $request->isJson()) {
            return $this->reject('Seules les requêtes POST en JSON sont acceptées.');
        }

        if ($request->user('sanctum')?->banned_at !== null) {
            return response()->json(['errors' => [['message' => 'Compte suspendu.']]], 403);
        }

        $query = $request->json('query');

        if (! is_string($query) || strlen($query) > 10000) {
            return $this->reject('Requête absente, groupée ou trop longue.');
        }

        try {
            $document = Parser::parse($query, ['maxTokens' => 2000]);
        } catch (SyntaxError) {
            return $this->reject('Requête GraphQL invalide.');
        }

        $user = $request->user('sanctum');

        if ($user?->needsTwoFactorSetup()) {
            return response()->json(['errors' => [['message' => 'Activez la double authentification.']]], 403);
        }

        foreach ($document->definitions as $definition) {
            if (! $definition instanceof OperationDefinitionNode) {
                continue;
            }

            if ($definition->operation === 'mutation' && $user && ! $user->hasVerifiedEmail()) {
                return response()->json(['errors' => [['message' => 'Email non vérifié.']]], 403);
            }

            $selections = $definition->selectionSet->selections;
            $max = $definition->operation === 'mutation' ? 1 : 5;

            foreach ($selections as $selection) {
                if (! $selection instanceof FieldNode) {
                    return $this->reject('Fragments interdits à la racine.');
                }
            }

            if (count($selections) > $max) {
                return $this->reject("Trop de champs racine (maximum {$max}).");
            }
        }

        return $next($request);
    }

    private function reject(string $message): Response
    {
        return response()->json(['errors' => [['message' => $message]]], 400);
    }
}
