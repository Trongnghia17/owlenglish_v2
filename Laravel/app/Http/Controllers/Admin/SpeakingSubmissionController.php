<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamQuestion;
use App\Models\TestResult;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class SpeakingSubmissionController extends Controller
{
    private const CRITERIA = [
        'vocabulary' => 'VC',
        'grammar' => 'GM',
        'pronunciation' => 'PR',
        'fluency' => 'FL',
    ];

    private const CRITERIA_TITLES = [
        'vocabulary' => 'Vocabulary',
        'grammar' => 'Grammar',
        'pronunciation' => 'Pronunciation',
        'fluency' => 'Fluency',
    ];

    private const TRANSCRIPTION_SUPPORTED_EXTENSIONS = [
        'aac',
        'flac',
        'm4a',
        'mp3',
        'mp4',
        'mpeg',
        'mpga',
        'oga',
        'ogg',
        'webm',
        'wav',
    ];

    public function index(Request $request)
    {
        $status = $request->input('status', 'pending');
        $search = trim((string) $request->input('search', ''));

        $query = TestResult::query()
            ->with(['user', 'skill', 'section.examSkill', 'test', 'grader'])
            ->where('status', 'submitted')
            ->where(function ($query) {
                $query->whereHas('skill', fn ($skill) => $skill->where('skill_type', 'speaking'))
                    ->orWhereHas('section.examSkill', fn ($skill) => $skill->where('skill_type', 'speaking'));
            });

        if ($status === 'pending') {
            $query->whereNull('speaking_feedback');
        } elseif ($status === 'graded') {
            $query->whereNotNull('speaking_feedback');
        }

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                if (is_numeric($search)) {
                    $query->orWhere('id', (int) $search);
                }

                $query->orWhereHas('user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                })
                    ->orWhereHas('skill', fn ($skill) => $skill->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('section', fn ($section) => $section->where('title', 'like', "%{$search}%"))
                    ->orWhereHas('test', fn ($test) => $test->where('name', 'like', "%{$search}%"));
            });
        }

        $submissions = $query->latest()->paginate(15)->appends($request->except('page'));

        return view('admin.speaking-submissions.index', compact('submissions', 'status', 'search'));
    }

    public function edit(TestResult $speakingSubmission)
    {
        $this->ensureSpeakingSubmission($speakingSubmission);

        $speakingSubmission->load(['user', 'skill', 'section.examSkill', 'test', 'grader']);

        return view('admin.speaking-submissions.edit', [
            'submission' => $speakingSubmission,
            'criteria' => self::CRITERIA,
            'criteriaTitles' => self::CRITERIA_TITLES,
            'feedback' => $this->normalizeFeedback($speakingSubmission->speaking_feedback),
            'parts' => $this->buildPartSubmissions(
                $speakingSubmission->answers ?? [],
                $speakingSubmission->speaking_feedback
            ),
        ]);
    }

    public function update(Request $request, TestResult $speakingSubmission)
    {
        $this->ensureSpeakingSubmission($speakingSubmission);

        $validated = $request->validate([
            'teacher_note' => 'nullable|string|max:5000',
            'standard_title' => 'nullable|string|max:255',
            'summary_notes' => 'nullable|array',
            'summary_notes.*' => 'nullable|string|max:1000',
            'parts' => 'required|array|min:1',
            'parts.*.key' => 'required|string|max:120',
            'parts.*.title' => 'required|string|max:255',
            'parts.*.part_number' => 'nullable|integer|min:1|max:3',
            'parts.*.section_id' => 'nullable|integer',
            'parts.*.question_id' => 'nullable|integer',
            'parts.*.prompt' => 'nullable|string',
            'parts.*.answer' => 'nullable|string',
            'parts.*.transcript' => 'nullable|string',
            'parts.*.scores.vocabulary' => 'required|numeric|min:0|max:9',
            'parts.*.scores.grammar' => 'required|numeric|min:0|max:9',
            'parts.*.scores.pronunciation' => 'required|numeric|min:0|max:9',
            'parts.*.scores.fluency' => 'required|numeric|min:0|max:9',
            'parts.*.teacher_note' => 'nullable|string|max:5000',
            'parts.*.criteria' => 'nullable|array',
            'parts.*.criteria.*.strengths' => 'nullable|string|max:5000',
            'parts.*.criteria.*.weaknesses' => 'nullable|string|max:5000',
            'parts.*.details' => 'nullable|array',
            'parts.*.details.*.original' => 'nullable|string|max:2000',
            'parts.*.details.*.explanation' => 'nullable|string|max:5000',
            'parts.*.details.*.correction' => 'nullable|string|max:5000',
        ]);

        $this->validateHalfBandScores($validated['parts']);

        $partsFeedback = collect($validated['parts'])
            ->map(fn ($part, $index) => $this->buildPartFeedback($part, $index))
            ->values()
            ->all();

        $rawOverallScore = $this->calculateSpeakingOverallRaw($partsFeedback);
        $overallScore = $rawOverallScore === null ? null : $this->roundIeltsBand($rawOverallScore);
        $summaryNotes = collect($validated['summary_notes'] ?? [])
            ->map(fn ($note) => trim((string) $note))
            ->filter()
            ->values()
            ->all();

        $speakingSubmission->update([
            'score' => $overallScore ?? 0,
            'speaking_feedback' => [
                'version' => 1,
                'scores' => [
                    'overall' => $overallScore,
                ],
                'overall_score' => $overallScore,
                'raw_overall_score' => $rawOverallScore === null ? null : round($rawOverallScore, 4),
                'teacher_note' => trim((string) ($validated['teacher_note'] ?? '')),
                'standard_title' => trim((string) ($validated['standard_title'] ?? '')),
                'summary_notes' => $summaryNotes,
                'parts' => $partsFeedback,
                'graded_at' => Carbon::now()->toISOString(),
            ],
            'graded_by' => auth()->id(),
            'graded_at' => Carbon::now(),
        ]);

        return redirect()
            ->route('admin.speaking-submissions.edit', $speakingSubmission)
            ->with('success', 'Đã lưu kết quả chấm Speaking theo từng part.');
    }

    public function transcribe(Request $request, TestResult $speakingSubmission)
    {
        $this->ensureSpeakingSubmission($speakingSubmission);

        $validated = $request->validate([
            'part_key' => 'required|string|max:120',
        ]);

        $audioFiles = $this->findPartAudioFiles(
            $speakingSubmission->answers ?? [],
            $validated['part_key']
        );

        if (empty($audioFiles)) {
            return response()->json([
                'success' => false,
                'message' => 'Part này chưa có file audio để tạo transcript.',
            ], 422);
        }

        try {
            $audioTranscripts = collect($audioFiles)
                ->map(function (array $audioFile, int $index) use ($audioFiles) {
                    $text = $this->transcribeAudioFile($audioFile);
                    $label = $audioFile['label'] ?? 'Audio ' . ($index + 1);

                    return [
                        ...$audioFile,
                        'text' => $text,
                        'display_text' => count($audioFiles) > 1
                            ? trim($label . ":\n" . $text)
                            : $text,
                    ];
                })
                ->filter(fn ($item) => trim((string) ($item['text'] ?? '')) !== '')
                ->values()
                ->all();

            $text = collect($audioTranscripts)->pluck('display_text')->implode("\n\n");
            $this->savePartTranscriptToAnswers($speakingSubmission, $validated['part_key'], $text, $audioTranscripts);
            $this->savePartTranscriptToFeedback($speakingSubmission, $validated['part_key'], $text);

            return response()->json([
                'success' => true,
                'text' => $text,
                'audio_count' => count($audioFiles),
                'question_transcripts' => collect($audioTranscripts)
                    ->map(fn ($item) => [
                        'question_number' => $item['question_number'] ?? null,
                        'text' => $item['text'] ?? '',
                    ])
                    ->values()
                    ->all(),
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage() ?: 'Không tạo được transcript từ audio.',
            ], 422);
        }
    }

    private function ensureSpeakingSubmission(TestResult $submission): void
    {
        $submission->loadMissing(['skill', 'section.examSkill']);

        $skillType = $submission->skill?->skill_type ?? $submission->section?->examSkill?->skill_type;

        abort_unless($skillType === 'speaking', 404);
    }

    private function normalizeFeedback(?array $feedback): array
    {
        $feedback = $feedback ?? [];

        return [
            'overall_score' => $feedback['overall_score'] ?? ($feedback['scores']['overall'] ?? null),
            'raw_overall_score' => $feedback['raw_overall_score'] ?? null,
            'teacher_note' => (string) ($feedback['teacher_note'] ?? ''),
            'standard_title' => (string) ($feedback['standard_title'] ?? 'TIÊU CHUẨN OWL MARK - LEVEL 6.0'),
            'summary_notes' => $feedback['summary_notes'] ?? [
                'Điểm nằm ở cuối cùng, nhưng em nhớ xem các lỗi được chấm cá nhân hóa theo chính bài nói của mình để cải thiện rồi hãy xem điểm sau nha!',
                'Bài nói này được chia theo từng tiêu chí để em hiểu rõ điểm mạnh và điểm yếu của mình.',
                'Mục tiêu là cải thiện band điểm dựa vào chính bài nói và transcript của em.',
            ],
        ];
    }

    private function buildPartSubmissions(array $answers, ?array $feedback): array
    {
        $savedParts = collect($feedback['parts'] ?? [])->keyBy('key');
        $entries = $this->extractPartEntries($answers);

        if ($entries->isEmpty() && $savedParts->isNotEmpty()) {
            $entries = $savedParts->values()->map(fn ($part, $index) => [
                'key' => $part['key'] ?? 'part:' . ($index + 1),
                'title' => $part['title'] ?? 'Speaking Task ' . ($index + 1),
                'part_number' => (int) ($part['part_number'] ?? ($index + 1)),
                'section_id' => $part['section_id'] ?? null,
                'question_id' => $part['question_id'] ?? null,
                'prompt' => $part['prompt'] ?? '',
                'answer' => $part['answer'] ?? '',
                'transcript' => $part['transcript'] ?? '',
                'question_items' => $part['question_items'] ?? [],
                'answer_sections' => $part['answer_sections'] ?? [],
                'audio_items' => [],
                'answered_count' => 0,
            ]);
        }

        if ($entries->isEmpty()) {
            $entries = collect([[
                'key' => 'part:1',
                'title' => 'Speaking Task 1',
                'part_number' => 1,
                'section_id' => null,
                'question_id' => null,
                'prompt' => '',
                'answer' => '',
                'transcript' => '',
                'question_items' => [],
                'answer_sections' => [],
                'audio_items' => [],
                'answered_count' => 0,
            ]]);
        }

        return $entries
            ->values()
            ->map(function ($entry, $index) use ($savedParts) {
                $saved = $savedParts->get($entry['key']) ?? [];
                $scores = $this->normalizeCriterionScores($saved['scores'] ?? []);
                $savedTranscript = trim((string) ($saved['transcript'] ?? ''));
                $transcript = $savedTranscript !== '' ? $saved['transcript'] : ($entry['transcript'] ?? '');

                return [
                    ...$entry,
                    'prompt' => $saved['prompt'] ?? ($entry['prompt'] ?? ''),
                    'part_number' => $entry['part_number'] ?: $index + 1,
                    'transcript' => $transcript,
                    'question_items' => $this->applyTranscriptFallbackToQuestionItems(
                        $entry['question_items'] ?? [],
                        (string) $transcript
                    ),
                    'scores' => $scores,
                    'raw_part_score' => $saved['raw_part_score'] ?? $this->calculatePartRawScore($scores),
                    'rounded_part_score' => $saved['rounded_part_score'] ?? null,
                    'teacher_note' => (string) ($saved['teacher_note'] ?? ''),
                    'criteria' => $this->normalizeCriteriaFeedback($saved['criteria'] ?? []),
                    'details' => $this->normalizeDetails($saved['details'] ?? []),
                ];
            })
            ->all();
    }

    private function extractPartEntries(array $answers): \Illuminate\Support\Collection
    {
        $entries = collect();
        $questionPrompts = $this->getQuestionPrompts($answers);

        foreach ($answers as $answer) {
            $partNumber = $this->inferPartNumber($answer['part'] ?? '', $entries->count() + 1);
            $sectionId = $answer['section_id'] ?? null;
            $questionId = $answer['question_id'] ?? null;
            $key = $sectionId ? "section:{$sectionId}" : "part:{$partNumber}";
            $entry = $entries->firstWhere('key', $key);
            $questionNumber = $answer['question_number'] ?? null;
            $prompt = trim((string) ($questionPrompts[$questionId] ?? ''));
            $rawAnswer = trim(strip_tags((string) ($answer['user_answer'] ?? '')));
            $answerText = $this->formatSubmittedAnswer($answer['user_answer'] ?? '');

            if (!$entry) {
                $entry = [
                    'key' => $key,
                    'title' => $this->formatPartTitle($answer['part'] ?? '', $partNumber),
                    'part_number' => $partNumber,
                    'section_id' => $sectionId,
                    'question_id' => $questionId,
                    'prompt_lines' => [],
                    'answer_lines' => [],
                    'answer_sections' => [],
                    'audio_items' => [],
                    'question_items' => [],
                    'answered_count' => 0,
                    'transcript' => '',
                ];
            }

            if ($prompt !== '') {
                $entry['prompt_lines'][] = trim(($questionNumber ? "{$questionNumber}. " : '') . $prompt);
            }

            if ($rawAnswer !== '') {
                $entry['answered_count']++;
            }

            if ($answerText !== '') {
                $entry['answer_lines'][] = trim(($questionNumber ? "{$questionNumber}. " : '') . $answerText);
            }

            $partTranscript = trim((string) ($answer['part_transcript'] ?? $answer['transcript'] ?? ''));
            $questionTranscript = trim((string) ($answer['question_transcript'] ?? ''));

            if ($partTranscript !== '') {
                $entry['transcript'] = $partTranscript;
            }

            $entry['question_items'][] = [
                'number' => $questionNumber ?: count($entry['question_items']) + 1,
                'question_id' => $questionId,
                'prompt' => $prompt,
                'answer' => $answerText,
                'transcript' => $questionTranscript,
            ];

            $entry['answer_sections'] = array_merge(
                $entry['answer_sections'],
                $this->normalizeAnswerSections($answer['answer_sections'] ?? [])
            );

            $audioUrl = $this->resolvePublicMediaUrl(
                $answer['audio_path'] ?? '',
                $answer['audio_url'] ?? ''
            );

            if ($audioUrl !== '') {
                $entry['audio_items'][] = [
                    'label' => 'Question ' . ($questionNumber ?: count($entry['audio_items']) + 1),
                    'url' => $audioUrl,
                    'name' => $answer['audio_original_name'] ?? basename((string) ($answer['audio_path'] ?? 'audio')),
                ];
            }

            $entries = $entries->reject(fn ($item) => $item['key'] === $key)->push($entry);
        }

        return $entries->map(function ($entry) {
            $entry['prompt'] = implode("\n\n", array_unique($entry['prompt_lines']));
            $entry['answer'] = implode("\n\n", $entry['answer_lines']);
            $entry['transcript'] = $entry['transcript'] ?? '';
            $entry['question_items'] = collect($entry['question_items'] ?? [])
                ->unique(fn ($item) => implode('|', [
                    $item['number'] ?? '',
                    $item['question_id'] ?? '',
                    $item['prompt'] ?? '',
                ]))
                ->values()
                ->all();
            $entry['answer_sections'] = collect($entry['answer_sections'])
                ->unique(fn ($section) => implode('|', [
                    $section['key'] ?? '',
                    $section['label'] ?? '',
                    $section['answer'] ?? '',
                ]))
                ->values()
                ->all();
            $entry['audio_items'] = collect($entry['audio_items'])
                ->unique(fn ($audio) => $audio['url'] ?? '')
                ->values()
                ->all();
            unset($entry['prompt_lines'], $entry['answer_lines']);

            return $entry;
        });
    }

    private function buildPartFeedback(array $part, int $index): array
    {
        $scores = $this->normalizeCriterionScores($part['scores'] ?? []);
        $rawPartScore = $this->calculatePartRawScore($scores);
        $roundedPartScore = $rawPartScore === null ? null : $this->roundIeltsBand($rawPartScore);

        return [
            'key' => $part['key'],
            'title' => $part['title'],
            'part_number' => (int) ($part['part_number'] ?? ($index + 1)),
            'section_id' => $part['section_id'] ?? null,
            'question_id' => $part['question_id'] ?? null,
            'prompt' => trim((string) ($part['prompt'] ?? '')),
            'answer' => trim((string) ($part['answer'] ?? '')),
            'transcript' => trim((string) ($part['transcript'] ?? '')),
            'scores' => [
                ...$scores,
                'raw_part_score' => $rawPartScore === null ? null : round($rawPartScore, 4),
                'part_score' => $rawPartScore === null ? null : round($rawPartScore, 2),
                'rounded_part_score' => $roundedPartScore,
            ],
            'raw_part_score' => $rawPartScore === null ? null : round($rawPartScore, 4),
            'rounded_part_score' => $roundedPartScore,
            'teacher_note' => trim((string) ($part['teacher_note'] ?? '')),
            'criteria' => $this->buildCriteriaFeedback($part['criteria'] ?? []),
            'details' => $this->buildDetailsFeedback($part['details'] ?? []),
        ];
    }

    private function resolvePublicMediaUrl(string $path, string $fallbackUrl = ''): string
    {
        $mediaPath = $this->normalizePublicMediaPath($path);

        if ($mediaPath === '' && $this->isLocalPublicMediaUrl($fallbackUrl)) {
            $mediaPath = $this->normalizePublicMediaPath($fallbackUrl);
        }

        if ($mediaPath === '') {
            return trim($fallbackUrl);
        }

        $encodedPath = collect(explode('/', $mediaPath))
            ->filter(fn ($segment) => $segment !== '')
            ->map(fn ($segment) => rawurlencode($segment))
            ->implode('/');

        return url('/api/public/media/' . $encodedPath);
    }

    private function isLocalPublicMediaUrl(string $url): bool
    {
        $url = trim($url);

        if ($url === '') {
            return false;
        }

        $parsedPath = parse_url($url, PHP_URL_PATH);
        $path = ltrim(is_string($parsedPath) ? $parsedPath : $url, '/');

        return !str_contains($url, '://')
            || str_starts_with($path, 'storage/')
            || str_starts_with($path, 'api/public/media/');
    }

    private function normalizePublicMediaPath(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            return '';
        }

        $parsedPath = parse_url($path, PHP_URL_PATH);
        $path = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : $path;
        $path = rawurldecode(ltrim($path, '/'));
        $path = preg_replace('#^(?:storage|api/public/media)/#', '', $path) ?? '';

        if ($path === '' || str_contains($path, '..')) {
            return '';
        }

        return $path;
    }

    private function normalizeCriterionScores(array $scores): array
    {
        $normalized = [];

        foreach (array_keys(self::CRITERIA) as $key) {
            if (!isset($scores[$key]) || $scores[$key] === '') {
                $normalized[$key] = null;
                continue;
            }

            $normalized[$key] = (float) $scores[$key];
        }

        return $normalized;
    }

    private function buildCriteriaFeedback(array $criteria): array
    {
        $normalized = [];

        foreach (self::CRITERIA_TITLES as $key => $title) {
            $saved = collect($criteria)->firstWhere('key', $key);
            $input = $criteria[$key] ?? $saved ?? [];

            $normalized[] = [
                'key' => $key,
                'title' => $title,
                'strengths' => trim((string) ($input['strengths'] ?? '')),
                'weaknesses' => trim((string) ($input['weaknesses'] ?? '')),
            ];
        }

        return $normalized;
    }

    private function normalizeCriteriaFeedback(array $criteria): array
    {
        return collect($this->buildCriteriaFeedback($criteria))
            ->mapWithKeys(fn ($item) => [$item['key'] => $item])
            ->all();
    }

    private function applyTranscriptFallbackToQuestionItems(array $questionItems, string $partTranscript): array
    {
        $questionTranscripts = $this->extractQuestionTranscriptsFromPartTranscript($partTranscript);

        return collect($questionItems)
            ->map(function ($item) use ($questionTranscripts) {
                $number = (int) ($item['number'] ?? 0);

                if (trim((string) ($item['transcript'] ?? '')) === '' && isset($questionTranscripts[$number])) {
                    $item['transcript'] = $questionTranscripts[$number];
                }

                return $item;
            })
            ->all();
    }

    private function extractQuestionTranscriptsFromPartTranscript(string $partTranscript): array
    {
        $partTranscript = trim($partTranscript);

        if ($partTranscript === '') {
            return [];
        }

        preg_match_all(
            '/(?:^|\n{2,})Question\s+(\d+):\s*\n?([\s\S]*?)(?=\n{2,}Question\s+\d+:|$)/i',
            $partTranscript,
            $matches,
            PREG_SET_ORDER
        );

        return collect($matches)
            ->mapWithKeys(fn ($match) => [(int) $match[1] => trim((string) $match[2])])
            ->filter()
            ->all();
    }

    private function savePartTranscriptToAnswers(
        TestResult $submission,
        string $partKey,
        string $transcript,
        array $audioTranscripts = []
    ): void
    {
        $answers = is_array($submission->answers) ? $submission->answers : [];

        if (empty($answers)) {
            return;
        }

        $transcriptsByPath = collect($audioTranscripts)
            ->filter(fn ($item) => !empty($item['path']))
            ->keyBy('path');

        $answers = collect($answers)
            ->map(function ($answer) use ($partKey, $transcript, $transcriptsByPath) {
                if (!is_array($answer)) {
                    return $answer;
                }

                if ($this->answerPartKey($answer) === $partKey) {
                    $answer['part_transcript'] = $transcript;

                    $audioPath = (string) ($answer['audio_path'] ?? '');
                    $audioTranscript = $transcriptsByPath->get($audioPath);

                    if ($audioTranscript) {
                        $answer['question_transcript'] = trim((string) ($audioTranscript['text'] ?? ''));
                    }
                }

                return $answer;
            })
            ->all();

        $submission->update(['answers' => $answers]);
        $submission->refresh();
    }

    private function savePartTranscriptToFeedback(TestResult $submission, string $partKey, string $transcript): void
    {
        $feedback = $submission->speaking_feedback;

        if (!is_array($feedback) || !isset($feedback['parts']) || !is_array($feedback['parts'])) {
            return;
        }

        $matched = false;
        $feedback['parts'] = collect($feedback['parts'])
            ->map(function ($part) use ($partKey, $transcript, &$matched) {
                if (!is_array($part) || ($part['key'] ?? null) !== $partKey) {
                    return $part;
                }

                $part['transcript'] = $transcript;
                $matched = true;

                return $part;
            })
            ->all();

        if (!$matched) {
            return;
        }

        $submission->update(['speaking_feedback' => $feedback]);
        $submission->refresh();
    }

    private function buildDetailsFeedback(array $details): array
    {
        return collect($details)
            ->map(fn ($detail) => [
                'original' => trim((string) ($detail['original'] ?? '')),
                'explanation' => trim((string) ($detail['explanation'] ?? '')),
                'correction' => trim((string) ($detail['correction'] ?? '')),
            ])
            ->filter(fn ($detail) => $detail['original'] !== '' || $detail['explanation'] !== '' || $detail['correction'] !== '')
            ->values()
            ->all();
    }

    private function normalizeAnswerSections(array $sections): array
    {
        return collect($sections)
            ->map(fn ($section, $index) => [
                'key' => trim((string) ($section['key'] ?? '')),
                'label' => trim((string) ($section['label'] ?? '')),
                'order' => (int) ($section['order'] ?? ($index + 1)),
                'answer' => trim((string) ($section['answer'] ?? '')),
            ])
            ->filter(fn ($section) => $section['key'] !== '' || $section['label'] !== '' || $section['answer'] !== '')
            ->sortBy('order')
            ->values()
            ->all();
    }

    private function normalizeDetails(array $details): array
    {
        $normalized = $this->buildDetailsFeedback($details);

        return empty($normalized)
            ? [
                ['original' => '', 'explanation' => '', 'correction' => ''],
                ['original' => '', 'explanation' => '', 'correction' => ''],
            ]
            : $normalized;
    }

    private function validateHalfBandScores(array $parts): void
    {
        $errors = [];

        foreach ($parts as $partIndex => $part) {
            foreach (array_keys(self::CRITERIA) as $scoreKey) {
                $score = (float) ($part['scores'][$scoreKey] ?? -1);
                $scaled = $score * 2;

                if (abs($scaled - round($scaled)) > 0.00001) {
                    $errors["parts.{$partIndex}.scores.{$scoreKey}"] =
                        'Điểm IELTS Speaking chỉ được nhập số nguyên hoặc .5 (ví dụ 6.0, 6.5, 7.0).';
                }
            }
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function calculatePartRawScore(array $scores): ?float
    {
        $criterionScores = collect(array_keys(self::CRITERIA))
            ->map(fn ($key) => $scores[$key] ?? null)
            ->filter(fn ($score) => is_numeric($score));

        if ($criterionScores->count() !== count(self::CRITERIA)) {
            return null;
        }

        return (float) $criterionScores->average();
    }

    private function calculateSpeakingOverallRaw(array $parts): ?float
    {
        $partScores = collect($parts)
            ->pluck('raw_part_score')
            ->filter(fn ($score) => is_numeric($score));

        return $partScores->isEmpty() ? null : (float) $partScores->average();
    }

    private function roundIeltsBand(float $score): float
    {
        $score = max(0, min(9, $score));
        $base = floor($score);
        $fraction = $score - $base;

        if ($fraction < 0.25) {
            return (float) $base;
        }

        if ($fraction < 0.75) {
            return min(9.0, $base + 0.5);
        }

        return min(9.0, $base + 1.0);
    }

    private function getQuestionPrompts(array $answers): array
    {
        $questionIds = collect($answers)
            ->pluck('question_id')
            ->filter()
            ->unique()
            ->values();

        if ($questionIds->isEmpty()) {
            return [];
        }

        return ExamQuestion::query()
            ->whereIn('id', $questionIds)
            ->get(['id', 'content', 'feedback', 'hint'])
            ->mapWithKeys(function (ExamQuestion $question) {
                $prompt = $this->cleanPromptContent(
                    $question->content ?: $question->hint ?: $question->feedback ?: ''
                );

                return [$question->id => $prompt];
            })
            ->all();
    }

    private function cleanPromptContent(string $content): string
    {
        return trim(preg_replace("/(\r\n|\r|\n){3,}/", "\n\n", $content) ?? '');
    }

    private function inferPartNumber(string $label, int $fallback): int
    {
        if (preg_match('/(?:task|part)\s*(\d+)/i', $label, $matches)) {
            return (int) $matches[1];
        }

        return min(3, max(1, $fallback));
    }

    private function formatPartTitle(string $label, int $partNumber): string
    {
        $label = trim($label);

        if ($label !== '' && preg_match('/speaking\s*(task|part)\s*\d+|part\s*\d+/i', $label)) {
            return $label;
        }

        return 'Speaking Task ' . $partNumber;
    }

    private function answerPartKey(array $answer, int $fallbackPart = 1): string
    {
        $sectionId = $answer['section_id'] ?? null;

        if ($sectionId) {
            return "section:{$sectionId}";
        }

        $partNumber = $this->inferPartNumber($answer['part'] ?? '', $fallbackPart);

        return "part:{$partNumber}";
    }

    private function findPartAudioFiles(array $answers, string $partKey): array
    {
        $audioFiles = [];

        foreach ($answers as $answer) {
            if (!is_array($answer)) {
                continue;
            }

            $answerPartKey = $this->answerPartKey($answer, count($audioFiles) + 1);

            if ($answerPartKey !== $partKey || empty($answer['audio_path'])) {
                continue;
            }

            $questionNumber = $answer['question_number'] ?? null;

            $audioFiles[] = [
                'path' => $answer['audio_path'],
                'name' => $answer['audio_original_name'] ?? basename((string) $answer['audio_path']),
                'question_id' => $answer['question_id'] ?? null,
                'question_number' => $questionNumber,
                'label' => 'Question ' . ($questionNumber ?: count($audioFiles) + 1),
            ];
        }

        return collect($audioFiles)
            ->unique('path')
            ->values()
            ->all();
    }

    private function transcribeAudioFile(array $audioFile): string
    {
        $disk = Storage::disk('public');
        $path = (string) ($audioFile['path'] ?? '');

        if ($path === '' || !$disk->exists($path)) {
            throw new \RuntimeException('Không tìm thấy file audio đã nộp.');
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (!in_array($extension, self::TRANSCRIPTION_SUPPORTED_EXTENSIONS, true)) {
            throw new \RuntimeException(
                'Định dạng audio này chưa hỗ trợ tạo transcript. Hỗ trợ: ' . implode(', ', self::TRANSCRIPTION_SUPPORTED_EXTENSIONS) . '.'
            );
        }

        $maxAudioMb = (int) config('services.faster_whisper.max_audio_mb', 200);

        if ($maxAudioMb > 0 && $disk->size($path) > ($maxAudioMb * 1024 * 1024)) {
            throw new \RuntimeException("File audio vượt quá {$maxAudioMb} MB nên chưa thể tạo transcript tự động.");
        }

        $absolutePath = $disk->path($path);
        $python = trim((string) config('services.faster_whisper.python', 'python'));
        $scriptPath = $this->resolveLocalPath(
            trim((string) config('services.faster_whisper.script', 'scripts/faster_whisper_transcribe.py'))
        );
        $model = trim((string) config('services.faster_whisper.model', 'small.en'));

        if ($python === '') {
            throw new \RuntimeException('Chưa cấu hình Python để chạy faster-whisper.');
        }

        if ($model === '') {
            throw new \RuntimeException('Chưa cấu hình model faster-whisper.');
        }

        if ($scriptPath === '' || !is_file($scriptPath)) {
            throw new \RuntimeException('Không tìm thấy script faster-whisper để tạo transcript.');
        }

        $device = trim((string) config('services.faster_whisper.device', 'cpu')) ?: 'cpu';
        $computeType = trim((string) config('services.faster_whisper.compute_type', 'int8')) ?: 'int8';
        $beamSize = max(1, (int) config('services.faster_whisper.beam_size', 5));

        $arguments = [
            $python,
            $scriptPath,
            $absolutePath,
            '--model',
            $model,
            '--device',
            $device,
            '--compute-type',
            $computeType,
            '--beam-size',
            (string) $beamSize,
        ];

        $language = trim((string) config('services.faster_whisper.language', 'en'));

        if ($language !== '') {
            $arguments[] = '--language';
            $arguments[] = $language;
        }

        $process = new Process($arguments, base_path(), [
            'PYTHONIOENCODING' => 'utf-8',
            'PYTHONUTF8' => '1',
        ]);
        $timeout = (int) config('services.faster_whisper.timeout', 300);
        $process->setTimeout($timeout > 0 ? $timeout : null);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new \RuntimeException('Tạo transcript quá lâu, hãy tăng FASTER_WHISPER_TIMEOUT hoặc dùng model nhỏ hơn.');
        }

        $output = trim($process->getOutput());
        $payload = $this->decodeTranscriptionPayload($output);

        if (!$process->isSuccessful()) {
            $message = is_array($payload) ? trim((string) ($payload['message'] ?? '')) : '';
            $message = $message !== '' ? $message : trim($process->getErrorOutput() ?: $output);

            throw new \RuntimeException($message ?: 'faster-whisper chưa xử lý được file audio này.');
        }

        if (!is_array($payload)) {
            throw new \RuntimeException('faster-whisper không trả về kết quả hợp lệ.');
        }

        if (($payload['success'] ?? false) !== true) {
            throw new \RuntimeException(
                trim((string) ($payload['message'] ?? 'faster-whisper chưa xử lý được file audio này.'))
            );
        }

        return trim((string) ($payload['text'] ?? ''));
    }

    private function resolveLocalPath(string $path): string
    {
        if ($path === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) || str_starts_with($path, '/') || str_starts_with($path, '\\\\')) {
            return $path;
        }

        return base_path($path);
    }

    private function decodeTranscriptionPayload(string $output): ?array
    {
        if ($output === '') {
            return null;
        }

        try {
            $payload = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($payload) ? $payload : null;
    }

    private function formatSubmittedAnswer(mixed $answer): string
    {
        $value = trim(strip_tags((string) $answer));

        if ($value === '') {
            return 'Chưa nộp audio.';
        }

        if ($value === 'recorded') {
            return 'Đã ghi âm câu trả lời.';
        }

        if (str_starts_with($value, 'uploaded:')) {
            return 'Đã tải lên file ' . trim(substr($value, 9));
        }

        return $value;
    }
}
