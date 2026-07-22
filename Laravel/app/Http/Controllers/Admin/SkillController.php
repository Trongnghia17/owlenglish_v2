<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamSkill;
use App\Models\Exam;
use App\Models\ExamFilter;
use App\Models\ExamSection;
use App\Models\ExamTest;
use App\Support\AdminSkillPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SkillController extends Controller
{
    private const DEFAULT_QUESTION_TYPE_OPTIONS = [
        'multiple_choice' => 'Multiple Choice',
        'true_false_not_given' => 'True/False/Not Given',
        'yes_no_not_given' => 'Yes/No/Not Given',
        'matching_information' => 'Matching Information',
        'matching_headings' => 'Matching Headings',
        'matching_features' => 'Matching Features',
        'matching_sentence_endings' => 'Matching Sentence Endings',
        'sentence_completion' => 'Sentence Completion',
        'summary_completion' => 'Summary Completion',
        'note_completion' => 'Note Completion',
        'table_completion' => 'Table Completion',
        'flow_chart_completion' => 'Flow-chart Completion',
        'diagram_label_completion' => 'Diagram Label Completion',
        'short_answer_questions' => 'Short-answer Questions',
    ];

    private const LISTENING_QUESTION_TYPE_OPTIONS = [
        'multiple_choice' => 'Multiple choice',
        'matching' => 'Matching',
        'plan_map_diagram_labelling' => 'Plan / map / diagram labelling',
        'form_completion' => 'Form completion',
        'note_completion' => 'Note completion',
        'table_completion' => 'Table completion',
        'flow_chart_completion' => 'Flow-chart completion',
        'summary_completion' => 'Summary completion',
        'sentence_completion' => 'Sentence completion',
        'short_answer_questions' => 'Short-answer questions',
    ];

    private const LEGACY_QUESTION_TYPE_OPTIONS = [
        'short_text' => 'Short Text',
        'fill_in_blank' => 'Fill in Blank',
        'table_selection' => 'Table Selection',
        'essay' => 'Essay',
        'speaking' => 'Speaking',
    ];

    private static function questionTypeOptionsFor(string $skillType): array
    {
        return $skillType === 'listening'
            ? self::LISTENING_QUESTION_TYPE_OPTIONS
            : self::DEFAULT_QUESTION_TYPE_OPTIONS;
    }

    private static function questionTypeLabels(): array
    {
        return self::LISTENING_QUESTION_TYPE_OPTIONS
            + self::DEFAULT_QUESTION_TYPE_OPTIONS
            + self::LEGACY_QUESTION_TYPE_OPTIONS;
    }

    private static function questionTypeValues(): array
    {
        return array_keys(self::questionTypeLabels());
    }

    /**
     * Display a listing of skills.
     */
    public function index(Request $request)
    {
        $query = ExamSkill::with(['examTest.exam']);

        // Filter by skill type
        if ($request->filled('skill_type')) {
            $query->where('skill_type', $request->skill_type);
        }

        // Filter by exam
        if ($request->filled('exam_id')) {
            $query->whereHas('examTest', function ($q) use ($request) {
                $q->where('exam_id', $request->exam_id);
            });
        }

        // Filter by test
        if ($request->filled('test_id')) {
            $query->where('exam_test_id', $request->test_id);
        }

        // Search by name
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        $skills = $query->latest()->paginate(15);

        // Get all exams and tests for filter dropdowns
        $exams = Exam::orderBy('name')->get();
        $tests = ExamTest::orderBy('name')->get();

        return view('admin.skills.index', compact('skills', 'exams', 'tests'));
    }

    /**
     * Show the form for creating a new skill.
     */
    public function create()
    {

        $exams = Exam::with('tests')->orderBy('name')->get();

        return view('admin.skills.create', compact('exams'));
    }

    /**
     * Store a newly created skill.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'exam_test_id' => 'required|exists:exam_tests,id',
            'skill_type' => 'required|in:reading,writing,listening,speaking',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'audio_file' => 'nullable|file|mimes:mp3,wav,ogg,m4a|max:102400',
            'time_limit' => 'required|integer|min:1',
            'is_online' => 'nullable|boolean',
        ]);

        // Verify that exam_test_id belongs to the selected exam_id
        $examTest = ExamTest::where('id', $validated['exam_test_id'])
            ->where('exam_id', $validated['exam_id'])
            ->firstOrFail();

        // Handle image upload
        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $imagePath = $image->store('skills', 'public');
            $validated['image'] = $imagePath;
        }

        if ($request->hasFile('audio_file')) {
            $audioFile = $request->file('audio_file');
            $validated['audio_file'] = $audioFile->store('skills/audio', 'public');
        }

        // Remove exam_id from validated data as it's not in the database table
        unset($validated['exam_id']);

        // Ensure is_active is always boolean (true or false)
        $validated['is_active'] = $request->has('is_active') ? true : false;

        // Ensure is_online is boolean
        $validated['is_online'] = $request->has('is_online') ? true : false;

        $skill = ExamSkill::create($validated);

        return redirect()->route('admin.skills.edit', $skill)
            ->with('success', 'Skill đã được tạo thành công!');
    }

    /**
     * Display the specified skill.
     */
    public function show(ExamSkill $skill)
    {
        $skill->load(['examTest.exam', 'sections.questionGroups.questions']);

        return view('admin.skills.show', compact('skill'));
    }

    /**
     * Show the form for editing the specified skill.
     */
    public function edit(ExamSkill $skill)
    {
        $exams = Exam::with('tests')->orderBy('name')->get();

        // mục đích để lấy ra type của exam
        $exam_id = ExamTest::where('id', $skill->exam_test_id)->value('exam_id');
        $examFirst = $exams->firstWhere('id', $exam_id);
        $skill->load([
            'sections.questionGroups.questions',
            'sections.questions',
            'examTest.exam',
            'sections.filters'
        ]);

        $skillFilters = ExamFilter::where('type', 'skill')
            ->where('exam_type', $examFirst->type)
            ->whereNull('parent_id')
            ->with([
                'children' => function ($q) {
                    $q->where('type', 'group')
                        ->with(['children' => function ($qq) {
                            $qq->where('type', 'value');
                        }]);
                }
            ])
            ->get()
            ->keyBy(fn($item) => Str::slug($item->name));

        if ($skill->isSpeaking()) {
            $questionTypeOptions = ['speaking' => 'Speaking'];
        } elseif (
            $examFirst->type === 'ielts' &&
            strtolower($skill->skill_type) === 'writing'
        ) {
            $questionTypeOptions = ExamFilter::query()
                ->where('type', 'value')
                ->whereHas('parent', function ($q) {
                    $q->whereIn('slug', [
                        'theo-dang-task-1',
                        'theo-dang-task-2'
                    ]);
                })
                ->orderBy('sort_order')
                ->pluck('name', 'slug')
                ->mapWithKeys(fn ($name, $slug) => [
                    str_replace('-', '_', $slug) => $name
                ])
                ->toArray();
        } else {
            $questionTypeOptions = ExamFilter::query()
                ->where('type', 'value')
                ->whereHas('parent', function ($q) use ($skill, $examFirst) {
                    $q->where('name', 'Theo dạng')
                        ->whereHas('parent', function ($q2) use ($skill, $examFirst) {
                            $q2->where('type', 'skill')
                                ->where('exam_type', $examFirst->type)
                                ->whereRaw('LOWER(name) = ?', [
                                    strtolower($skill->skill_type)
                                ]);
                        });
                })
                ->orderBy('sort_order')
                ->pluck('name', 'slug')
                ->mapWithKeys(fn ($name, $slug) => [
                    str_replace('-', '_', $slug) => $name
                ])
                ->toArray();
        }

        $questionTypeLabels = self::questionTypeLabels();
        $studentPreviewEndpoint = route('admin.skills.preview-current', $skill);

        return view('admin.skills.edit', compact(
            'skill',
            'exams',
            'skillFilters',
            'questionTypeOptions',
            'questionTypeLabels',
            'studentPreviewEndpoint'
        ));
    }

    /**
     * Update the specified skill.
     */
    public function update(Request $request, ExamSkill $skill)
    {
        $this->normalizeSectionQuestionPayload($request);

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'exam_test_id' => 'required|exists:exam_tests,id',
            'skill_type' => 'required|in:reading,writing,listening,speaking',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'audio_file' => 'nullable|file|mimes:mp3,wav,ogg,m4a|max:102400',
            'time_limit' => 'required|integer|min:1',
            'is_online' => 'nullable|boolean',
            'sections' => 'nullable|array',
            'sections.*.id' => 'nullable|integer',
            'sections.*.title' => 'nullable|string|max:255',
            'sections.*.content' => 'nullable|string',
            'sections.*.feedback' => 'nullable|string',
            'sections.*.content_format' => 'nullable|in:text,audio,video',
            'sections.*.audio_file' => 'nullable|file|mimes:mp3,wav,ogg,m4a|max:102400',
            'sections.*.groups' => 'nullable|array',
            'sections.*.groups.*.id' => 'nullable|integer',
            'sections.*.groups.*.title' => 'nullable|string|max:255',
            'sections.*.groups.*.content' => 'nullable|string',
            'sections.*.groups.*.question_type' => 'nullable|in:' . implode(',', self::questionTypeValues()),
            'sections.*.groups.*.instructions' => 'nullable|string',
            'sections.*.groups.*.number_of_options' => 'nullable|integer|min:2|max:10',
            'sections.*.groups.*.questions' => 'nullable|array',
            'sections.*.groups.*.questions.*.id' => 'nullable|integer',
            'sections.*.groups.*.questions.*.content' => 'nullable|string',
            'sections.*.groups.*.questions.*.answer_content' => 'nullable|string',
            'sections.*.groups.*.questions.*.answer_label' => 'nullable|string',
            'sections.*.groups.*.questions.*.feedback' => 'nullable|string',
            'sections.*.groups.*.questions.*.point' => 'nullable|numeric|min:0',
            'sections.*.groups.*.questions.*.question_span' => 'nullable|integer|in:1,2,3',
            'sections.*.groups.*.questions.*.question_type' => 'nullable|string',
            'sections.*.groups.*.questions.*.allow_multiple_selection' => 'nullable|boolean',
            'sections.*.groups.*.questions.*.count_each_correct' => 'nullable|boolean',
            // Answers for questions
            'sections.*.groups.*.questions.*.answers' => 'nullable|array',
            'sections.*.groups.*.questions.*.answers.*.content' => 'nullable|string',
            'sections.*.groups.*.questions.*.answers.*.feedback' => 'nullable|string',
            'sections.*.groups.*.questions.*.answers.*.is_correct' => 'nullable|boolean',
            // Direct questions (for writing)
            'sections.*.direct_questions' => 'nullable|array',
            'sections.*.direct_questions.*.id' => 'nullable|integer',
            'sections.*.direct_questions.*.content' => 'nullable|string',
            'sections.*.direct_questions.*.answer_content' => 'nullable|string',
            'sections.*.direct_questions.*.point' => 'nullable|numeric|min:0',
            'sections.*.direct_questions.*.feedback' => 'nullable|string',
            'sections.*.direct_questions.*.hint' => 'nullable|string',

            // dữ liệu filter theo kỹ năng
            'sections.*.exam_filters' => 'nullable|array',
            'sections.*.exam_filters.*' => 'nullable',
        ]);
        // Log validated data
        Log::info('Validated Data:', $validated);
        // Verify that exam_test_id belongs to the selected exam_id
        $examTest = ExamTest::where('id', $validated['exam_test_id'])
            ->where('exam_id', $validated['exam_id'])
            ->firstOrFail();

        // Handle image upload
        if ($request->hasFile('image')) {
            // Delete old image if exists
            if ($skill->image && Storage::disk('public')->exists($skill->image)) {
                Storage::disk('public')->delete($skill->image);
            }

            $image = $request->file('image');
            $imagePath = $image->store('skills', 'public');
            $validated['image'] = $imagePath;
        }

        if ($request->hasFile('audio_file')) {
            if ($skill->audio_file && Storage::disk('public')->exists($skill->audio_file)) {
                Storage::disk('public')->delete($skill->audio_file);
            }

            $audioFile = $request->file('audio_file');
            $validated['audio_file'] = $audioFile->store('skills/audio', 'public');
        }

        // Remove exam_id from validated data as it's not in the database table
        unset($validated['exam_id']);

        // Ensure is_active is always boolean (true or false)
        $validated['is_active'] = $request->has('is_active') ? true : false;

        // Ensure is_online is boolean
        $validated['is_online'] = $request->has('is_online') ? true : false;

        // Extract sections data before updating skill
        $sectionsData = $validated['sections'] ?? [];

        unset($validated['sections']);
        // Update skill basic info
        $skill->update($validated);

        // Process sections
        $this->processSections($skill, $sectionsData, $request);

        return redirect()->route('admin.skills.index')
            ->with('success', 'Skill đã được cập nhật thành công!');
    }

    public function previewCurrent(Request $request, ExamSkill $skill)
    {
        $this->normalizeSectionQuestionPayload($request);

        $validated = $request->validate([
            'exam_id' => 'required|exists:exams,id',
            'exam_test_id' => 'required|exists:exam_tests,id',
            'skill_type' => 'required|in:reading,writing,listening,speaking',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'audio_file' => 'nullable|file|mimes:mp3,wav,ogg,m4a|max:102400',
            'time_limit' => 'required|integer|min:1',
            'is_online' => 'nullable|boolean',
            'sections.*.audio_file' => 'nullable|file|mimes:mp3,wav,ogg,m4a|max:102400',
        ]);

        $examTest = ExamTest::with('exam')
            ->where('id', $validated['exam_test_id'])
            ->where('exam_id', $validated['exam_id'])
            ->firstOrFail();

        $token = (string) Str::uuid();
        $payload = $this->buildPreviewSkillPayload($skill, $request);

        Cache::put(AdminSkillPreview::cacheKey($token), $payload, now()->addHours(2));

        return response()->json([
            'success' => true,
            'url' => $this->studentPreviewUrl($skill, $token, $examTest, $validated['skill_type']),
            'token' => $token,
        ]);
    }

    private function studentPreviewUrl(
        ExamSkill $skill,
        ?string $previewToken = null,
        ?ExamTest $examTest = null,
        ?string $skillType = null
    ): string
    {
        $skill->loadMissing('examTest.exam');

        $frontendUrl = rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/');
        $skillType = strtolower($skillType ?: $skill->skill_type ?: 'reading');
        $examType = strtolower((string) ($examTest?->exam?->type ?? $skill->examTest?->exam?->type ?? ''));

        $path = $examType === 'toeic'
            ? "/toeic-{$skillType}/{$skill->id}"
            : "/exam/full/{$skill->id}/test/{$skillType}";

        $query = ['preview' => 'admin'];
        if ($previewToken) {
            $query['preview_token'] = $previewToken;
        }

        return "{$frontendUrl}{$path}?" . http_build_query($query);
    }

    private function buildPreviewSkillPayload(ExamSkill $skill, Request $request): array
    {
        $skill->loadMissing([
            'examTest.exam',
            'sections.questionGroups.questions',
            'sections.questions',
            'sections.filters',
        ]);

        $payload = $skill->toArray();
        $skillType = $request->input('skill_type', $skill->skill_type);
        $sectionsData = $request->input('sections', []);

        if (!is_array($sectionsData)) {
            $sectionsData = [];
        }

        $payload['id'] = $skill->id;
        $payload['exam_test_id'] = (int) $request->input('exam_test_id', $skill->exam_test_id);
        $payload['skill_type'] = $skillType;
        $payload['name'] = $request->input('name', $skill->name);
        $payload['description'] = $request->input('description', $skill->description);
        $payload['time_limit'] = (int) $request->input('time_limit', $skill->time_limit);
        $payload['is_active'] = $request->has('is_active') ? true : (bool) $skill->is_active;
        $payload['is_online'] = $request->has('is_online');
        $payload['image'] = $this->previewUploadedFilePath($request, 'image', 'preview/skills/images') ?? $skill->image;
        $payload['audio_file'] = $this->previewUploadedFilePath($request, 'audio_file', 'preview/skills/audio') ?? $skill->audio_file;
        $payload['sections'] = array_values(array_map(
            fn ($sectionData, $sectionIndex) => $this->buildPreviewSectionPayload(
                $skill,
                is_array($sectionData) ? $sectionData : [],
                (int) $sectionIndex,
                $request,
                $skillType
            ),
            $sectionsData,
            array_keys($sectionsData)
        ));
        $payload['admin_preview'] = true;

        return $payload;
    }

    private function buildPreviewSectionPayload(
        ExamSkill $skill,
        array $sectionData,
        int $sectionIndex,
        Request $request,
        string $skillType
    ): array {
        $sectionId = $this->nullableInteger($sectionData['id'] ?? null);
        $existingSection = $sectionId ? $skill->sections->firstWhere('id', $sectionId) : null;
        $sectionPayload = $existingSection ? $existingSection->toArray() : [];
        $previewSectionId = $sectionId ?: $this->previewSectionId($sectionIndex);
        $sectionAudio = $this->previewUploadedFilePath(
            $request,
            "sections.{$sectionIndex}.audio_file",
            'preview/sections/audio'
        );

        $sectionPayload['id'] = $previewSectionId;
        $sectionPayload['exam_skill_id'] = $skill->id;
        $sectionPayload['title'] = $sectionData['title'] ?? ($sectionPayload['title'] ?? '');
        $sectionPayload['content'] = $sectionData['content'] ?? ($sectionPayload['content'] ?? '');
        $sectionPayload['feedback'] = $sectionData['feedback'] ?? ($sectionPayload['feedback'] ?? '');
        $sectionPayload['content_format'] = $sectionData['content_format'] ?? ($sectionPayload['content_format'] ?? 'text');
        $sectionPayload['audio_file'] = $sectionAudio ?? ($sectionPayload['audio_file'] ?? null);
        $sectionPayload['metadata'] = is_array($sectionPayload['metadata'] ?? null) ? $sectionPayload['metadata'] : [];
        $sectionPayload['is_active'] = true;
        $sectionPayload['filters'] = $existingSection ? $existingSection->filters->toArray() : [];

        if ($skillType === 'writing') {
            $directQuestions = is_array($sectionData['direct_questions'] ?? null)
                ? $sectionData['direct_questions']
                : [];

            $sectionPayload['question_groups'] = [];
            $sectionPayload['questions'] = array_values(array_map(
                fn ($questionData, $questionIndex) => $this->buildPreviewDirectQuestionPayload(
                    $existingSection,
                    is_array($questionData) ? $questionData : [],
                    $previewSectionId,
                    $sectionIndex,
                    (int) $questionIndex
                ),
                $directQuestions,
                array_keys($directQuestions)
            ));

            return $sectionPayload;
        }

        $groupsData = is_array($sectionData['groups'] ?? null) ? $sectionData['groups'] : [];
        $sectionPayload['question_groups'] = array_values(array_map(
            fn ($groupData, $groupIndex) => $this->buildPreviewQuestionGroupPayload(
                $existingSection,
                is_array($groupData) ? $groupData : [],
                $previewSectionId,
                $sectionIndex,
                (int) $groupIndex
            ),
            $groupsData,
            array_keys($groupsData)
        ));
        $sectionPayload['questions'] = [];

        return $sectionPayload;
    }

    private function buildPreviewQuestionGroupPayload(
        $existingSection,
        array $groupData,
        int $sectionId,
        int $sectionIndex,
        int $groupIndex
    ): array {
        $groupId = $this->nullableInteger($groupData['id'] ?? null);
        $existingGroup = $existingSection && $groupId
            ? $existingSection->questionGroups->firstWhere('id', $groupId)
            : null;
        $groupPayload = $existingGroup ? $existingGroup->toArray() : [];
        $previewGroupId = $groupId ?: $this->previewGroupId($sectionIndex, $groupIndex);
        $questionType = $groupData['question_type'] ?? ($groupPayload['question_type'] ?? 'multiple_choice');
        $options = is_array($groupPayload['options'] ?? null) ? $groupPayload['options'] : [];
        $questionsData = is_array($groupData['questions'] ?? null) ? $groupData['questions'] : [];

        if (array_key_exists('number_of_options', $groupData)) {
            $options['number_of_options'] = (int) $groupData['number_of_options'];
        }

        $groupPayload['id'] = $previewGroupId;
        $groupPayload['exam_section_id'] = $sectionId;
        $groupPayload['title'] = $groupData['title'] ?? ($groupPayload['title'] ?? null);
        $groupPayload['content'] = $groupData['content'] ?? ($groupPayload['content'] ?? '');
        $groupPayload['question_type'] = $questionType;
        $groupPayload['instructions'] = $groupData['instructions'] ?? ($groupPayload['instructions'] ?? null);
        $groupPayload['options'] = $options;
        $groupPayload['is_active'] = true;
        $groupPayload['questions'] = array_values(array_map(
            fn ($questionData, $questionIndex) => $this->buildPreviewGroupedQuestionPayload(
                $existingGroup,
                is_array($questionData) ? $questionData : [],
                $sectionId,
                $previewGroupId,
                $questionType,
                $sectionIndex,
                $groupIndex,
                (int) $questionIndex
            ),
            $questionsData,
            array_keys($questionsData)
        ));

        return $groupPayload;
    }

    private function buildPreviewGroupedQuestionPayload(
        $existingGroup,
        array $questionData,
        int $sectionId,
        int $groupId,
        string $groupQuestionType,
        int $sectionIndex,
        int $groupIndex,
        int $questionIndex
    ): array {
        $questionId = $this->nullableInteger($questionData['id'] ?? null);
        $existingQuestion = $existingGroup && $questionId
            ? $existingGroup->questions->firstWhere('id', $questionId)
            : null;
        $questionPayload = $existingQuestion ? $existingQuestion->toArray() : [];
        $metadata = is_array($questionPayload['metadata'] ?? null) ? $questionPayload['metadata'] : [];

        $metadata['question_type'] = $questionData['question_type'] ?? $groupQuestionType;
        $metadata['answer_label'] = $questionData['answer_label'] ?? ($metadata['answer_label'] ?? null);
        $metadata['allow_multiple_selection'] = !empty($questionData['allow_multiple_selection']);
        $metadata['count_each_correct'] = !empty($questionData['count_each_correct']);

        if (isset($questionData['answers']) && is_array($questionData['answers'])) {
            $metadata['answers'] = $this->normalizePreviewAnswers($questionData['answers']);
        } elseif (!isset($metadata['answers'])) {
            $metadata['answers'] = [];
        }

        $questionPayload['id'] = $questionId ?: $this->previewQuestionId($sectionIndex, $groupIndex, $questionIndex);
        $questionPayload['exam_question_group_id'] = $groupId;
        $questionPayload['exam_section_id'] = null;
        $questionPayload['content'] = $questionData['content'] ?? ($questionPayload['content'] ?? '');
        $questionPayload['answer_content'] = $questionData['answer_content'] ?? ($questionPayload['answer_content'] ?? null);
        $questionPayload['point'] = $questionData['point'] ?? ($questionPayload['point'] ?? 1);
        $questionPayload['question_span'] = (int) ($questionData['question_span'] ?? ($questionPayload['question_span'] ?? 1));
        $questionPayload['feedback'] = $questionData['feedback'] ?? ($questionPayload['feedback'] ?? null);
        $questionPayload['metadata'] = $metadata;
        $questionPayload['is_active'] = true;

        return $questionPayload;
    }

    private function buildPreviewDirectQuestionPayload(
        $existingSection,
        array $questionData,
        int $sectionId,
        int $sectionIndex,
        int $questionIndex
    ): array {
        $questionId = $this->nullableInteger($questionData['id'] ?? null);
        $existingQuestion = $existingSection && $questionId
            ? $existingSection->questions->first(fn ($question) =>
                (int) $question->id === $questionId && $question->exam_question_group_id === null
            )
            : null;
        $questionPayload = $existingQuestion ? $existingQuestion->toArray() : [];

        $questionPayload['id'] = $questionId ?: $this->previewQuestionId($sectionIndex, 0, $questionIndex);
        $questionPayload['exam_question_group_id'] = null;
        $questionPayload['exam_section_id'] = $sectionId;
        $questionPayload['content'] = $questionData['content'] ?? ($questionPayload['content'] ?? '');
        $questionPayload['answer_content'] = $questionData['answer_content'] ?? ($questionPayload['answer_content'] ?? null);
        $questionPayload['point'] = $questionData['point'] ?? ($questionPayload['point'] ?? 1);
        $questionPayload['feedback'] = $questionData['feedback'] ?? ($questionPayload['feedback'] ?? null);
        $questionPayload['hint'] = $questionData['hint'] ?? ($questionPayload['hint'] ?? null);
        $questionPayload['metadata'] = is_array($questionPayload['metadata'] ?? null) ? $questionPayload['metadata'] : [];
        $questionPayload['is_active'] = true;

        return $questionPayload;
    }

    private function normalizePreviewAnswers(array $answers): array
    {
        return array_values(array_map(function ($answer) {
            $answer = is_array($answer) ? $answer : ['content' => $answer];
            $answer['content'] = $answer['content'] ?? '';
            $answer['feedback'] = $answer['feedback'] ?? '';
            $answer['is_correct'] = !empty($answer['is_correct']);

            return $answer;
        }, array_values($answers)));
    }

    private function previewUploadedFilePath(Request $request, string $key, string $directory): ?string
    {
        $file = $request->file($key);

        if (!$file || is_array($file) || !$file->isValid()) {
            return null;
        }

        return $file->store($directory, 'public');
    }

    private function nullableInteger($value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function previewSectionId(int $sectionIndex): int
    {
        return -($sectionIndex + 1);
    }

    private function previewGroupId(int $sectionIndex, int $groupIndex): int
    {
        return -(1000 + ($sectionIndex * 100) + $groupIndex + 1);
    }

    private function previewQuestionId(int $sectionIndex, int $groupIndex, int $questionIndex): int
    {
        return -(100000 + ($sectionIndex * 10000) + ($groupIndex * 100) + $questionIndex + 1);
    }

    private function normalizeSectionQuestionPayload(Request $request): void
    {
        $skillType = $request->input('skill_type');

        if (!in_array($skillType, ['reading', 'writing', 'listening', 'speaking'], true)) {
            return;
        }

        $sections = $request->input('sections', []);

        if (!is_array($sections)) {
            return;
        }

        foreach ($sections as $index => $sectionData) {
            if (!is_array($sectionData)) {
                continue;
            }

            if ($skillType === 'writing') {
                unset($sectionData['groups']);
            } else {
                unset($sectionData['direct_questions']);
            }

            $sections[$index] = $sectionData;
        }

        $request->merge(['sections' => $sections]);
    }

    /**
     * Process sections, question groups, and questions
     */
    private function processSections(ExamSkill $skill, array $sectionsData, Request $request)
    {

        $existingSectionIds = [];

        foreach ($sectionsData as $index => $sectionData) {
            $sectionId = $sectionData['id'] ?? null;
            $section = $sectionId ? $skill->sections()->findOrFail($sectionId) : null;

            // Prepare section data
            $sectionInfo = [
                'exam_skill_id' => $skill->id,
                'title' => $sectionData['title'] ?? '',
                'content' => $sectionData['content'] ?? '',
                'feedback' => $sectionData['feedback'] ?? '',
                'content_format' => $sectionData['content_format'] ?? 'text',
                'metadata' => [],
                'is_active' => true,
            ];

            $sectionAudioFile = $request->file("sections.$index.audio_file");
            if ($sectionAudioFile) {
                if ($section && $section->audio_file && Storage::disk('public')->exists($section->audio_file)) {
                    Storage::disk('public')->delete($section->audio_file);
                }

                $sectionInfo['audio_file'] = $sectionAudioFile->store('sections/audio', 'public');
            }

            // dd(2);
            // Update or create section
            if ($section) {
                $section->update($sectionInfo);
            } else {
                $section = $skill->sections()->create($sectionInfo);
            }

            $existingSectionIds[] = $section->id;
            if (array_key_exists('exam_filters', $sectionData)) {
                $this->syncSectionFilters(
                    $section,
                    $sectionData['exam_filters'] ?? []
                );
            }

            if ($skill->isSpeaking()) {
                $groupsData = $sectionData['groups'] ?? [];
                $this->processQuestionGroups($section, $groupsData);
                $this->processDirectQuestions($section, []);
            } elseif ($skill->isWriting()) {
                $this->processQuestionGroups($section, []);

                // Process direct questions (for writing)
                $directQuestionsData = $sectionData['direct_questions'] ?? [];
                $this->processDirectQuestions($section, $directQuestionsData);
            } else {
                // Process question groups (for reading/listening)
                $groupsData = $sectionData['groups'] ?? [];
                $this->processQuestionGroups($section, $groupsData);
                $this->processDirectQuestions($section, []);
            }

            $this->syncDerivedQuestionTypeFilters($section, $skill);
        }

        // Delete sections that are not in the request
        $sectionsToDelete = $skill->sections()->whereNotIn('id', $existingSectionIds)->get();
        foreach ($sectionsToDelete as $sectionToDelete) {
            if ($sectionToDelete->audio_file && Storage::disk('public')->exists($sectionToDelete->audio_file)) {
                Storage::disk('public')->delete($sectionToDelete->audio_file);
            }

            $sectionToDelete->delete();
        }
    }

    /**
     * Process question groups
     */
    private function processQuestionGroups($section, array $groupsData)
    {
        $existingGroupIds = [];

        foreach ($groupsData as $index => $groupData) {
            $groupId = $groupData['id'] ?? null;

            $options = [];

            // Add number_of_options for table_selection type
            if (isset($groupData['number_of_options'])) {
                $options['number_of_options'] = (int) $groupData['number_of_options'];
            }

            $groupInfo = [
                'exam_section_id' => $section->id,
                'title' => $groupData['title'] ?? null,
                'content' => $groupData['content'] ?? '',
                'question_type' => $groupData['question_type'] ?? 'multiple_choice',
                'instructions' => $groupData['instructions'] ?? null,
                'options' => $options,
                'is_active' => true,
            ];

            if ($groupId) {
                $group = $section->questionGroups()->findOrFail($groupId);
                $group->update($groupInfo);
                $existingGroupIds[] = $groupId;
            } else {
                $group = $section->questionGroups()->create($groupInfo);
                $existingGroupIds[] = $group->id;
            }

            // Process questions
            $questionsData = $groupData['questions'] ?? [];
            $this->processQuestions($group, $questionsData);
        }

        // Delete groups that are not in the request
        $section->questionGroups()->whereNotIn('id', $existingGroupIds)->delete();
    }

    /**
     * Process questions
     */
    private function processQuestions($group, array $questionsData)
    {
        $existingQuestionIds = [];

        foreach ($questionsData as $questionData) {
            $questionId = $questionData['id'] ?? null;

            // Prepare metadata with answers array and other question-specific data
            $metadata = [
                'question_type' => $questionData['question_type'] ?? $group->question_type ?? 'multiple_choice',
                'answer_label' => $questionData['answer_label'] ?? null,
                'allow_multiple_selection' => !empty($questionData['allow_multiple_selection']),
                'count_each_correct' => !empty($questionData['count_each_correct']),
            ];

            // Store answers in metadata if provided
            if (isset($questionData['answers']) && is_array($questionData['answers'])) {
                // Numeric gaps can appear after an answer is deleted. Reindexing is
                // required so JSON encodes this value as an array, not an object.
                $metadata['answers'] = array_values($questionData['answers']);
            }

            // Build question payload conservatively to avoid overwriting with empty values when keys are missing
            $questionInfo = [
                'exam_question_group_id' => $group->id,
                'exam_section_id' => null, // Belongs to group, not section
                'metadata' => $metadata,
                'is_active' => true,
            ];

            // Only set fields if they are actually present in request payload
            if (array_key_exists('content', $questionData)) {
                $questionInfo['content'] = $questionData['content'] ?? '';
            }
            if (array_key_exists('answer_content', $questionData)) {
                $questionInfo['answer_content'] = $questionData['answer_content']; // Backward compatibility
            }
            if (array_key_exists('feedback', $questionData)) {
                $questionInfo['feedback'] = $questionData['feedback'];
            }
            if (array_key_exists('point', $questionData)) {
                $questionInfo['point'] = $questionData['point'];
            }
            if (array_key_exists('question_span', $questionData)) {
                $questionInfo['question_span'] = (int) $questionData['question_span'];

                if ($questionInfo['question_span'] > 1) {
                    $questionInfo['point'] = $questionInfo['question_span'];
                }
            }

            if ($questionId) {
                $question = $group->questions()->findOrFail($questionId);
                $question->update($questionInfo);
                $existingQuestionIds[] = $questionId;
            } else {
                // For new questions, ensure content is set
                if (!isset($questionInfo['content'])) {
                    $questionInfo['content'] = '';
                }
                $question = $group->questions()->create($questionInfo);
                $existingQuestionIds[] = $question->id;
            }
        }

        // Delete questions that are not in the request
        $group->questions()->whereNotIn('id', $existingQuestionIds)->delete();
    }

    /**
     * Process direct questions (for writing)
     */
    private function processDirectQuestions($section, array $questionsData)
    {
        $existingQuestionIds = [];

        foreach ($questionsData as $questionData) {
            $questionId = $questionData['id'] ?? null;

            // Build conservatively to avoid wiping existing values when inputs are missing
            $questionInfo = [
                'exam_section_id' => $section->id,
                'exam_question_group_id' => null, // Direct to section, not group
                'metadata' => [],
                'is_active' => true,
            ];

            if (array_key_exists('content', $questionData)) {
                $questionInfo['content'] = $questionData['content'] ?? '';
            }
            if (array_key_exists('answer_content', $questionData)) {
                $questionInfo['answer_content'] = $questionData['answer_content'];
            }
            if (array_key_exists('point', $questionData)) {
                $questionInfo['point'] = $questionData['point'];
            }
            if (array_key_exists('feedback', $questionData)) {
                $questionInfo['feedback'] = $questionData['feedback'];
            }
            if (array_key_exists('hint', $questionData)) {
                $questionInfo['hint'] = $questionData['hint'];
            }

            if ($questionId) {
                // Find only direct questions (not belonging to any group)
                $question = $section->questions()->whereNull('exam_question_group_id')->findOrFail($questionId);
                $question->update($questionInfo);
                $existingQuestionIds[] = $questionId;
            } else {
                // For new questions, ensure content is set
                if (!isset($questionInfo['content'])) {
                    $questionInfo['content'] = '';
                }
                $question = $section->questions()->create($questionInfo);
                $existingQuestionIds[] = $question->id;
            }
        }

        // Delete direct questions that are not in the request (only direct questions, not group questions)
        $section->questions()->whereNull('exam_question_group_id')->whereNotIn('id', $existingQuestionIds)->delete();
    }

    private function syncSectionFilters(ExamSection $section, array $filters)
    {
        $filterIds = [];

        foreach ($filters as $filterValue) {
            if (is_array($filterValue)) {
                foreach ($filterValue as $id) {
                    $filterIds[] = $id;
                }
            } else {
                $filterIds[] = $filterValue;
            }
        }

        // xoá trùng + sync
        $section->filters()->sync(array_unique($filterIds));
    }

    private function syncDerivedQuestionTypeFilters(ExamSection $section, ExamSkill $skill): void
    {
        if (!$skill->isReading() && !$skill->isListening()) {
            return;
        }

        $examType = $skill->examTest?->exam?->type;
        $skillSlug = Str::slug($skill->skill_type);

        if (!$examType) {
            return;
        }

        $questionTypeFilters = ExamFilter::query()
            ->where('exam_type', $examType)
            ->where('type', 'value')
            ->whereHas('parent', function ($groupQuery) use ($skillSlug, $examType) {
                $groupQuery
                    ->where('type', 'group')
                    ->where('slug', 'like', 'theo-dang%')
                    ->whereHas('parent', function ($skillQuery) use ($skillSlug, $examType) {
                        $skillQuery
                            ->where('type', 'skill')
                            ->where('slug', $skillSlug)
                            ->where('exam_type', $examType);
                    });
            })
            ->get(['id', 'slug']);

        $questionTypes = $section->questionGroups()
            ->where('is_active', true)
            ->pluck('question_type')
            ->map(fn ($type) => Str::slug($type))
            ->unique();

        $derivedIds = $questionTypeFilters
            ->filter(fn ($filter) => $questionTypes->contains($filter->slug))
            ->pluck('id');

        $preservedIds = $section->filters()
            ->pluck('exam_filters.id')
            ->diff($questionTypeFilters->pluck('id'));

        $section->filters()->sync(
            $preservedIds->merge($derivedIds)->unique()->values()->all()
        );
    }


    /**
     * Remove the specified skill.
     */
    public function destroy(ExamSkill $skill)
    {
        $skill->delete();

        return redirect()->route('admin.skills.index')
            ->with('success', 'Skill đã được xóa thành công!');
    }

    /**
     * Toggle skill active status.
     */
    public function toggleActive(ExamSkill $skill)
    {
        $skill->update([
            'is_active' => !$skill->is_active
        ]);

        return back()->with('success', 'Trạng thái skill đã được cập nhật!');
    }

    /**
     * Get tests by exam (AJAX)
     */
    public function getTestsByExam(Request $request)
    {
        $examId = $request->get('exam_id');

        $tests = ExamTest::where('exam_id', $examId)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json($tests);
    }
}
