<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamFilter;
use App\Models\ExamSection;
use App\Models\ExamSkill;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ExamController extends Controller
{
    /**
     * Display a listing of exams.
     * GET /api/exams
     */
    public function index(Request $request): JsonResponse
    {
        $query = Exam::query();
        // Filter by type
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        // Filter by active status
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Search by name
        if ($request->has('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        // Include tests if requested
        if ($request->boolean('with_tests')) {
            $query->with('activeTests');
        }

        $exams = $query->orderBy('created_at', 'desc')->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $exams,
        ]);
    }

    /**
     * Display the specified exam.
     * GET /api/exams/{id}
     */
    public function show(Request $request, $id): JsonResponse
    {
        $query = Exam::query();

        // Include relationships if requested
        if ($request->boolean('with_tests')) {
            $query->with('tests.skills.sections.questionGroups.questions');
        }

        $exam = $query->find($id);

        if (!$exam) {
            return response()->json([
                'success' => false,
                'message' => 'Exam not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $exam,
        ]);
    }

    public function getExamDetails(int $examId)
    {
        $exam = Exam::with(['examTests' => function ($query) {
            $query->where('is_active', true)
                ->orderBy('id', 'asc')
                ->with(['examSkills' => function ($skillQuery) {
                    $skillQuery->where('is_active', true)
                        ->orderBy('skill_type', 'asc');
                }]);
        }])
            ->where('is_active', true)
            ->find($examId);

        if (!$exam) {
            return response()->json([
                'success' => false,
                'message' => 'Bộ đề không tồn tại hoặc không hoạt động.'
            ], 404);
        }

        $testsCount = $exam->examTests->count();

        $response = [
            'success' => true,
            'data' => [
                'id' => $exam->id,
                'name' => $exam->name,
                'total_tests' => $testsCount,
                'exam_type' => $exam->type,
                'tests' => $exam->examTests->map(function ($test) {
                    return [
                        'id' => $test->id,
                        'name' => $test->name,
                        'description' => $test->description,
                        'total_skills' => $test->examSkills->count(),
                        'skills' => $test->examSkills->map(function ($skill) {
                            return [
                                'id' => $skill->id,
                                'name' => $skill->name,
                                'skill_type' => $skill->skill_type,
                                'time_limit' => $skill->time_limit,
                            ];
                        })
                    ];
                }),
            ],
        ];
        return response()->json($response);
    }

    public function getListeningContent(Request $request, $skillId, $sectionId = null)
    {
        // 1. Lấy thông tin Skill cơ bản
        $skill = ExamSkill::select(['id', 'name', 'time_limit', 'skill_type', 'audio_file'])->find($skillId);

        if (!$skill) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy kỹ năng.'], 404);
        }

        // 2. Thiết lập truy vấn Sections
        $sectionsQuery = $skill->sections()
            ->with(['questionGroups.questions']);
        if ($sectionId) {
            $sectionsQuery->where('id', $sectionId);
        }

        // 4. Thực thi truy vấn
        $sections = $sectionsQuery->get();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $skill->id,
                'name' => $skill->name,
                'time_limit' => $skill->time_limit,
                'skill_type' => $skill->skill_type,
                'sections' => $sections, // Danh sách Sections đã được lọc
            ]
        ]);
    }

    public function getExamCollections(Request $request): JsonResponse
    {
        $query = Exam::query()->where('is_active', 1)->with('collections');

        // 🔹 Lọc theo type
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // 🔹 Lọc theo collections (SIDEBAR + TOP dùng chung)
        if ($request->filled('collectionIds')) {
            $collectionIds = is_array($request->collectionIds)
                ? $request->collectionIds
                : explode(',', $request->collectionIds);

            $query->whereHas('collections', function ($q) use ($collectionIds) {
                $q->whereIn('exam_collections.id', $collectionIds);
            });
        }

        // 🔹 Lọc theo level (Dễ / Vừa / Khó)
        if ($request->filled('level')) {
            $query->where('level', $request->level);
        }

        // 🔹 Active
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // 🔹 Search
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        $exams = $query
            ->orderBy('created_at', 'desc')
            ->paginate(3)
            ->appends($request->all());

        return response()->json([
            'success' => true,
            'data' => $exams
        ]);
    }

    public function getSectionFilters(Request $request): JsonResponse
    {
        $query = ExamSection::query()
            ->where('is_active', true)
            ->with([
                'filters',
                'skill.examTest.exam'
            ]);

        if ($request->filled('filters')) {
            $filterIds = is_array($request->filters)
                ? $request->filters
                : explode(',', $request->filters);
            $filterIds = collect($filterIds)
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $selectedFilters = ExamFilter::query()
                ->with('parent.parent')
                ->whereIn('id', $filterIds)
                ->where('is_active', true)
                ->when($request->filled('type'), fn ($filterQuery) =>
                    $filterQuery->where('exam_type', $request->type)
                )
                ->get()
                ->groupBy('parent_id');

            // Values in the same sidebar group are OR conditions. Different
            // groups (for example "Theo dạng" + "Theo phần") are AND conditions.
            foreach ($selectedFilters as $filtersInGroup) {
                $parent = $filtersInGroup->first()?->parent;
                $skillSlug = $parent?->parent?->slug;
                $isQuestionTypeGroup = str_starts_with((string) $parent?->slug, 'theo-dang');

                if ($isQuestionTypeGroup && in_array($skillSlug, ['reading', 'listening'], true)) {
                    $questionTypes = $filtersInGroup
                        ->pluck('slug')
                        ->filter()
                        ->map(fn ($slug) => str_replace('-', '_', $slug))
                        ->values();

                    // Question type is the source of truth. This also makes old
                    // sections filterable when their pivot tags were never saved.
                    $query->whereHas('questionGroups', function ($groupQuery) use ($questionTypes) {
                        $groupQuery->whereIn('question_type', $questionTypes);
                    });
                    continue;
                }

                $idsInGroup = $filtersInGroup->pluck('id');
                $query->whereHas('filters', function ($filterQuery) use ($idsInGroup) {
                    $filterQuery->whereIn('exam_filters.id', $idsInGroup);
                });
            }
        }

        $query->whereHas('skill', function ($skillQuery) use ($request) {
            $skillQuery->where('is_active', true)
                ->whereHas('examTest', function ($testQuery) use ($request) {
                    $testQuery->where('is_active', true)
                        ->whereHas('exam', function ($examQuery) use ($request) {
                            $examQuery->where('is_active', true)
                                ->whereHas('collections', function ($collectionQuery) {
                                    $collectionQuery->where('is_active', true);
                                });

                            if ($request->filled('type')) {
                                $examQuery->where('type', $request->type);
                            }

                            if ($request->filled('level')) {
                                $examQuery->where('level', $request->level);
                            }

                            if ($request->filled('collectionIds')) {
                                $collectionIds = is_array($request->collectionIds)
                                    ? $request->collectionIds
                                    : explode(',', $request->collectionIds);

                                $examQuery->whereIn('exam_collection_id', $collectionIds);
                            }
                        });
                });
        });

        if ($request->filled('search')) {
            $query->where('title', 'like', '%' . $request->search . '%');
        }

        $sort = $request->get('sort', 'newest');

        switch ($sort) {
            case 'oldest':
                $query->orderBy('created_at', 'asc');
                break;

            case 'name':
                $query->orderBy('title', 'asc');
                break;

            case 'newest':
            default:
                $query->orderBy('created_at', 'desc');
                break;
        }


        $sections = $query
            ->paginate(9)
            ->appends($request->all());

        $sections->getCollection()->transform(function ($section) {
            $exam = $section->skill?->examTest?->exam;
            $section->level = optional(
                $section->skill?->examTest?->exam
            )->level;
            $section->exam_id = optional($exam)->id;
            $section->skill_image = $section->skill?->image;
            return $section;
        });


        return response()->json([
            'success' => true,
            'data' => $sections
        ]);
    }
}
