<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExamSection;
use App\Models\ExamSkill;
use App\Support\AdminSkillPreview;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class ExamSectionController extends Controller
{
    /**
     * Display a specific section.
     * GET /api/sections/{id}
     */
    public function show(Request $request, $id): JsonResponse
    {
        if ($request->query('preview') === 'admin' && $request->filled('preview_token')) {
            $skill = Cache::get(AdminSkillPreview::cacheKey((string) $request->query('preview_token')));

            if (!is_array($skill)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Preview section not found or expired',
                ], 404);
            }

            $section = collect($skill['sections'] ?? [])->firstWhere('id', (int) $id);

            if (!$section) {
                return response()->json([
                    'success' => false,
                    'message' => 'Preview section not found or expired',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $section,
            ]);
        }

        $query = ExamSection::query();

        if ($request->boolean('with_questions')) {
            $query->with(['questionGroups.questions', 'questions', 'filters']);
        }

        $section = $query->find($id);

        if (!$section) {
            return response()->json([
                'success' => false,
                'message' => 'Section not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $section,
        ]);
    }
}
