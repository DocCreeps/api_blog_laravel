<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function verifyEmail(string $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return response()->json(['message' => 'Email vérifié.']);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'Email de vérification envoyé si nécessaire.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        PasswordBroker::sendResetLink($request->validate(['email' => ['required', 'email']]));

        // Réponse identique, que le compte existe ou non
        return response()->json(['message' => 'Si ce compte existe, un email a été envoyé.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $status = PasswordBroker::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
        });

        abort_unless($status === PasswordBroker::PASSWORD_RESET, 422, 'Lien invalide ou expiré.');

        return response()->json(['message' => 'Mot de passe réinitialisé.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $user = $request->user();
        $user->update(['password' => $data['password']]);
        // La session courante est conservée, les autres sont révoquées
        $user->tokens()->whereKeyNot($user->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Mot de passe modifié.']);
    }

    public function export(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'profile' => $user->only(['name', 'email', 'bio', 'created_at']),
            'posts' => $user->posts()->withTrashed()->get(['title', 'content', 'created_at']),
            'comments' => $user->comments()->withTrashed()->get(['content', 'created_at']),
            'bookmarks' => $user->bookmarks()->pluck('title'),
            'liked_posts' => $user->likes()->pluck('title'),
            'following' => $user->following()->pluck('name'),
            'reports' => Report::where('user_id', $user->id)->get(['reason', 'created_at']),
        ]);
    }

    /** Anonymise le compte : les articles et commentaires restent, sans identité. */
    public function destroy(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password:sanctum']]);
        $user = $request->user();
        abort_if($user->role === UserRole::ADMIN, 422, 'Un admin ne peut pas supprimer son compte.');

        DB::transaction(function () use ($user) {
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            foreach (['bookmarks', 'likes', 'following', 'followers', 'followedCategories'] as $relation) {
                $user->$relation()->detach();
            }
            DB::table('like_comment')->where('user_id', $user->id)->delete();
            $user->notifications()->delete();
            $user->tokens()->delete();
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            $user->forceFill([
                'name' => 'Compte supprimé',
                'email' => "deleted-{$user->id}@invalid.local",
                'password' => Str::random(40),
                'role' => UserRole::READER,
                'bio' => null,
                'avatar_path' => null,
                'email_verified_at' => null,
                'banned_at' => now(),
            ])->saveQuietly();
        });

        return response()->json(['message' => 'Compte supprimé.']);
    }

    public function adminLogs(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === UserRole::ADMIN, 403);

        return response()->json(AdminLog::latest('id')->paginate(50));
    }
}
