<?php

namespace App\GraphQL;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Mews\Purifier\Facades\Purifier;
use Nuwave\Lighthouse\Exceptions\ValidationException as GraphQLValidationException;

class Input
{
    /** Même nettoyage XSS et mêmes règles que l'API REST. */
    public static function validate(array $args, array $rules): array
    {
        foreach (['title', 'content', 'excerpt', 'name', 'bio', 'reason'] as $key) {
            if (isset($args[$key])) {
                $args[$key] = Purifier::clean($args[$key], ['AutoFormat.AutoParagraph' => false]);
            }
        }

        // Les enums GraphQL arrivent sous forme d'objets PHP
        if (($args['status'] ?? null) instanceof \BackedEnum) {
            $args['status'] = $args['status']->value;
        }

        return self::guard(fn () => Validator::make($args, $rules)->validate());
    }

    public static function find(string $model, mixed $id): \Illuminate\Database\Eloquent\Model
    {
        return $model::find($id) ?? throw new \GraphQL\Error\UserError('Ressource introuvable.');
    }

    /** Expose les erreurs de validation Laravel au format GraphQL. */
    public static function guard(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $e) {
            throw GraphQLValidationException::withMessages($e->errors());
        }
    }
}
