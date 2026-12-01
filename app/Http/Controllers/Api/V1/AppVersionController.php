<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\AppVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppVersionController extends ApiController
{
    /**
     * GET /api/v1/app/version?platform=android&version=1.0.3[&app=member|admin][&package=in.fitnix.admin][&build=26120116]
     *
     * Public. The live member app sends only platform and version; it gets the member app's settings.
     * The staff app sends app=admin (or its package name) and may send its build (Android versionCode).
     */
    public function __invoke(Request $request, AppVersionService $versions): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['sometimes', Rule::in(AppVersionService::PLATFORMS)],
            'version' => ['required', 'string', 'max:20', 'regex:/^\d+(\.\d+){0,3}$/'],
        ], ['version.regex' => 'Version must look like 1.2.3.']);

        // Optional, new parameters: never a reason to refuse the request.
        $app = $versions->resolveApp(
            is_string($request->query('app')) ? strtolower($request->query('app')) : null,
            is_string($request->query('package')) ? $request->query('package') : null,
        );
        $build = filter_var($request->query('build'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);

        $result = $versions->check($app, $data['platform'] ?? 'android', $data['version'], $build === false ? null : $build);

        $message = match (true) {
            $result['force_update'] => 'A required update is available. Please update the app to continue.',
            $result['update_available'] => 'A new version of the app is available.',
            default => 'App is up to date.',
        };

        return $this->success($result, $message);
    }
}
