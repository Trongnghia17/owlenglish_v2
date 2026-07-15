@extends('layouts.app')

@section('content')
    @php
        $partRows = old('parts', $parts);
        $skill = $submission->skill ?? $submission->section?->examSkill;
        $title = $submission->test?->name ?? $skill?->name ?? $submission->section?->title ?? 'Speaking Test';
        $overallScore = $feedback['overall_score'];
        $rawOverallScore = $feedback['raw_overall_score'];
        $summaryNotes = array_values((array) old('summary_notes', $feedback['summary_notes']));
        while (count($summaryNotes) < 3) {
            $summaryNotes[] = '';
        }
    @endphp

    <div class="container-fluid p-4">
        <div class="row mb-4">
            <div class="col-12">
                <div class="border-bottom pb-3 mb-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h1 class="mb-1 h2 fw-bold">Chấm bài Speaking #{{ $submission->id }}</h1>
                        <p class="mb-0 text-muted">{{ $title }} - {{ $submission->user?->name ?? 'Học sinh' }}</p>
                    </div>
                    <a href="{{ route('admin.speaking-submissions.index') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i>Quay lại
                    </a>
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.speaking-submissions.update', $submission) }}">
            @csrf
            @method('PUT')

            <div class="speaking-admin-dashboard mb-4">
                <div class="speaking-admin-score-grid">
                    <div class="speaking-admin-score-card speaking-admin-score-card--primary">
                        <span>Speaking Overall</span>
                        <strong data-overall-score-preview>{{ is_numeric($overallScore) ? number_format((float) $overallScore, 1) : '-' }}</strong>
                        <small data-overall-raw-preview>
                            {{ is_numeric($rawOverallScore) ? 'Raw ' . number_format((float) $rawOverallScore, 4) : 'Tự tính khi nhập điểm' }}
                        </small>
                    </div>
                    <div class="speaking-admin-formula-card">
                        <div class="speaking-admin-formula-title">Công thức chấm</div>
                        <p>Part score = (VC + GM + PR + FL) / 4.</p>
                        <p>Speaking Overall = trung bình các Part, làm tròn về .0 hoặc .5.</p>
                    </div>
                    <div class="speaking-admin-note-card">
                        <label class="form-label fw-semibold" for="teacher_note">Nhận xét chung cho toàn bài</label>
                        <textarea id="teacher_note" name="teacher_note" class="form-control" rows="3"
                            placeholder="Lời nhắn chung cho học sinh sau khi hoàn thành Speaking">{{ old('teacher_note', $feedback['teacher_note']) }}</textarea>
                    </div>
                </div>

                <div class="speaking-admin-summary-card mt-3">
                    <div class="row g-3">
                        <div class="col-lg-4">
                            <label class="form-label fw-semibold" for="standard_title">Tiêu đề Owl Mark</label>
                            <input id="standard_title" name="standard_title" class="form-control"
                                value="{{ old('standard_title', $feedback['standard_title']) }}"
                                placeholder="TIÊU CHUẨN OWL MARK - LEVEL 6.0">
                        </div>
                        @foreach($summaryNotes as $noteIndex => $summaryNote)
                            <div class="col-lg-{{ $noteIndex === 0 ? '8' : '6' }}">
                                <label class="form-label fw-semibold">Ghi chú summary {{ $noteIndex + 1 }}</label>
                                <textarea name="summary_notes[{{ $noteIndex }}]" class="form-control" rows="2"
                                    placeholder="Nội dung hiển thị trong card tổng hợp">{{ $summaryNote }}</textarea>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <ul class="nav nav-pills speaking-part-tabs" role="tablist">
                @foreach($partRows as $partIndex => $part)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link {{ $loop->first ? 'active' : '' }}"
                            id="part-tab-{{ $partIndex }}"
                            data-bs-toggle="pill"
                            data-bs-target="#part-panel-{{ $partIndex }}"
                            type="button"
                            role="tab"
                            aria-controls="part-panel-{{ $partIndex }}"
                            aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                            {{ $part['title'] ?? 'Speaking Task ' . ($partIndex + 1) }}
                        </button>
                    </li>
                @endforeach
            </ul>

            <div class="tab-content speaking-part-content">
                @foreach($partRows as $partIndex => $part)
                    @php
                        $partTitle = $part['title'] ?? 'Speaking Task ' . ($partIndex + 1);
                        $partDetails = $part['details'] ?? [
                            ['original' => '', 'explanation' => '', 'correction' => ''],
                            ['original' => '', 'explanation' => '', 'correction' => ''],
                        ];
                        $partNumber = $part['part_number'] ?? ($partIndex + 1);
                        $answerSections = collect($part['answer_sections'] ?? [])
                            ->filter(fn ($section) => !empty($section['key']) || !empty($section['label']) || !empty($section['answer']))
                            ->sortBy('order')
                            ->values();
                        $partScore = $part['rounded_part_score'] ?? ($part['scores']['rounded_part_score'] ?? null);
                        $partRawScore = $part['raw_part_score'] ?? ($part['scores']['raw_part_score'] ?? null);
                        $questionItems = collect($part['question_items'] ?? [])
                            ->filter(fn ($item) => !empty($item['prompt']) || !empty($item['transcript']) || !empty($item['answer']))
                            ->values();
                    @endphp
                    <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}"
                        id="part-panel-{{ $partIndex }}"
                        role="tabpanel"
                        aria-labelledby="part-tab-{{ $partIndex }}"
                        tabindex="0">
                        <div class="row g-4 speaking-admin-workspace">
                            <div class="col-xl-5">
                                <aside class="speaking-admin-panel speaking-grade-sticky">
                                    <div class="speaking-admin-panel-header">
                                        <div>
                                            <h2>Bài nói của học sinh</h2>
                                            <p>Nộp lúc {{ $submission->created_at?->format('d/m/Y H:i') }}</p>
                                        </div>
                                        <div class="speaking-admin-panel-actions">
                                            <span>{{ $part['answered_count'] ?? 0 }} audio</span>
                                            @if(!empty($part['audio_items']))
                                                <button type="button"
                                                    class="btn btn-sm btn-outline-primary speaking-transcribe-button"
                                                    data-transcribe-audio
                                                    data-part-key="{{ $part['key'] ?? 'part:' . ($partIndex + 1) }}">
                                                    <i class="bi bi-magic me-1"></i>Tạo transcript từ audio
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="speaking-preview-content">
                                        <div class="speaking-essay-meta">
                                            <span>Đề bài</span>
                                            <span>Part {{ $partNumber }}</span>
                                        </div>
                                        @if($questionItems->isNotEmpty())
                                            <div class="speaking-question-answer-list" data-question-answer-list>
                                                @foreach($questionItems as $questionItem)
                                                    @php
                                                        $questionTranscript = trim((string) ($questionItem['transcript'] ?? ''));
                                                        $questionNumber = $questionItem['number'] ?? $loop->iteration;
                                                    @endphp
                                                    <div class="speaking-question-answer-card"
                                                        data-question-transcript-card
                                                        data-question-number="{{ $questionNumber }}">
                                                        <div class="speaking-question-number">{{ $questionNumber }}.</div>
                                                        <div class="speaking-question-content">
                                                            @if(!empty($questionItem['prompt']))
                                                                <div class="speaking-question-prompt">{!! $questionItem['prompt'] !!}</div>
                                                            @endif
                                                            <div class="speaking-question-transcript {{ $questionTranscript === '' ? 'is-empty' : '' }}"
                                                                data-question-transcript
                                                                data-empty-text="Chưa có transcript.">
                                                                {!! nl2br(e($questionTranscript !== '' ? '"' . $questionTranscript . '"' : 'Chưa có transcript.')) !!}
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @elseif(!empty($part['prompt']))
                                            <div class="speaking-prompt-preview">
                                                {!! $part['prompt'] !!}
                                            </div>

                                            <div class="speaking-essay-label">Trạng thái câu trả lời</div>
                                            <div class="speaking-essay-preview">
                                                {!! nl2br(e($part['answer'] ?? 'Học sinh chưa có audio.')) !!}
                                            </div>

                                            <div class="speaking-essay-label">Transcript bài nói</div>
                                            <div class="speaking-essay-preview speaking-student-transcript-preview {{ trim((string) ($part['transcript'] ?? '')) === '' ? 'is-empty' : '' }}"
                                                data-student-transcript-preview
                                                data-empty-text="Chưa có transcript.">
                                                {!! nl2br(e(trim((string) ($part['transcript'] ?? '')) !== '' ? $part['transcript'] : 'Chưa có transcript.')) !!}
                                            </div>
                                        @endif

                                        @if(!empty($part['audio_items']))
                                            <div class="speaking-essay-label">Audio đã nộp</div>
                                            <div class="speaking-audio-list">
                                                @foreach($part['audio_items'] as $audioItem)
                                                    <div class="speaking-audio-card">
                                                        <div class="speaking-audio-title">
                                                            <i class="bi bi-soundwave me-1"></i>
                                                            {{ $audioItem['label'] ?? 'Audio ' . $loop->iteration }}
                                                            <span>{{ $audioItem['name'] ?? '' }}</span>
                                                        </div>
                                                        <audio controls preload="metadata" src="{{ $audioItem['url'] ?? '' }}"></audio>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if($answerSections->isNotEmpty())
                                            <div class="speaking-essay-label">Ghi chú khi làm bài</div>
                                            <div class="speaking-note-list">
                                                @foreach($answerSections as $answerSection)
                                                    <div class="speaking-note-card">
                                                        <div class="speaking-note-title">
                                                            {{ $answerSection['label'] ?? 'Note ' . $loop->iteration }}
                                                        </div>
                                                        <div>{!! nl2br(e($answerSection['answer'] ?? '')) !!}</div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </aside>
                            </div>

                            <div class="col-xl-7">
                                <section class="speaking-task-card" data-part-card data-part-number="{{ $partNumber }}">
                                    <div class="speaking-task-card-header">
                                        <div>
                                            <span>Part {{ $partNumber }}</span>
                                            <h2>{{ $partTitle }}</h2>
                                        </div>
                                    </div>

                                    <input type="hidden" name="parts[{{ $partIndex }}][key]" value="{{ $part['key'] ?? 'part:' . ($partIndex + 1) }}">
                                    <input type="hidden" name="parts[{{ $partIndex }}][title]" value="{{ $partTitle }}">
                                    <input type="hidden" name="parts[{{ $partIndex }}][part_number]" value="{{ $partNumber }}">
                                    <input type="hidden" name="parts[{{ $partIndex }}][section_id]" value="{{ $part['section_id'] ?? '' }}">
                                    <input type="hidden" name="parts[{{ $partIndex }}][question_id]" value="{{ $part['question_id'] ?? '' }}">
                                    <textarea name="parts[{{ $partIndex }}][prompt]" class="d-none">{{ $part['prompt'] ?? '' }}</textarea>
                                    <textarea name="parts[{{ $partIndex }}][answer]" class="d-none">{{ $part['answer'] ?? '' }}</textarea>
                                    <textarea name="parts[{{ $partIndex }}][transcript]" class="d-none">{{ $part['transcript'] ?? '' }}</textarea>
                                    <textarea name="parts[{{ $partIndex }}][teacher_note]" class="d-none">{{ $part['teacher_note'] ?? '' }}</textarea>

                                    <div class="speaking-task-score-grid">
                                        <div class="speaking-task-score-total">
                                            <span>Part Band</span>
                                            <strong class="part-score-value">{{ is_numeric($partScore) ? number_format((float) $partScore, 1) : '-' }}</strong>
                                            <small class="part-raw-score">
                                                {{ is_numeric($partRawScore) ? 'Raw ' . number_format((float) $partRawScore, 4) : 'Chưa đủ 4 tiêu chí' }}
                                            </small>
                                        </div>

                                        @foreach($criteria as $scoreKey => $scoreLabel)
                                            <label class="speaking-score-field">
                                                <span>{{ $scoreLabel }}</span>
                                                <input type="number"
                                                    name="parts[{{ $partIndex }}][scores][{{ $scoreKey }}]"
                                                    class="form-control speaking-score-input"
                                                    min="0" max="9" step="0.5" inputmode="decimal"
                                                    value="{{ $part['scores'][$scoreKey] ?? '' }}"
                                                    placeholder="0.0"
                                                    required>
                                            </label>
                                        @endforeach
                                    </div>

                                    <div class="speaking-grade-section">
                                        <div class="speaking-grade-section-header speaking-grade-section-header--collapsible">
                                            <div>
                                                <span>1. Overall</span>
                                                <small>Nhận xét theo 4 tiêu chí IELTS Speaking</small>
                                            </div>
                                            <button type="button" class="speaking-section-toggle toggle-grade-section"
                                                aria-expanded="true" aria-label="Thu gọn phần Overall"
                                                title="Thu gọn">
                                                <i class="bi bi-chevron-up"></i>
                                            </button>
                                        </div>

                                        <div class="speaking-grade-section-body">
                                            <div class="speaking-criteria-list">
                                                @foreach($criteriaTitles as $criterionKey => $criterionTitle)
                                                    @php $criterion = $part['criteria'][$criterionKey] ?? []; @endphp
                                                    <div class="speaking-criterion-card">
                                                        <h3>{{ $criterionTitle }}</h3>
                                                        <div class="row g-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-success fw-semibold">Điểm mạnh</label>
                                                                <textarea name="parts[{{ $partIndex }}][criteria][{{ $criterionKey }}][strengths]"
                                                                    class="form-control" rows="3"
                                                                    placeholder="Ví dụ: Ý rõ, trả lời tự nhiên...">{{ $criterion['strengths'] ?? '' }}</textarea>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-danger fw-semibold">Điểm yếu</label>
                                                                <textarea name="parts[{{ $partIndex }}][criteria][{{ $criterionKey }}][weaknesses]"
                                                                    class="form-control" rows="3"
                                                                    placeholder="Ví dụ: Ngập ngừng nhiều, phát âm âm cuối chưa rõ...">{{ $criterion['weaknesses'] ?? '' }}</textarea>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>

                                    <div class="speaking-grade-section">
                                        <div class="speaking-grade-section-header speaking-grade-section-header--detail">
                                            <div>
                                                <span>2. Detail</span>
                                                <small>Câu/đoạn cần highlight, giải thích lỗi và cách sửa</small>
                                            </div>
                                            <div class="speaking-grade-section-actions">
                                                <button type="button" class="btn btn-sm btn-outline-primary add-detail-row"
                                                    data-part-index="{{ $partIndex }}">
                                                    <i class="bi bi-plus-circle me-1"></i>Thêm lỗi
                                                </button>
                                                <button type="button" class="speaking-section-toggle toggle-grade-section"
                                                    aria-expanded="true" aria-label="Thu gọn phần Detail"
                                                    title="Thu gọn">
                                                    <i class="bi bi-chevron-up"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="speaking-grade-section-body">
                                            <div class="detail-rows speaking-detail-list" data-part-index="{{ $partIndex }}">
                                                @foreach($partDetails as $detailIndex => $detail)
                                                    <div class="detail-row speaking-detail-card">
                                                        <div class="speaking-detail-card-header">
                                                            <div class="detail-row-title">Lỗi #{{ $detailIndex + 1 }}</div>
                                                            <button type="button" class="btn btn-sm btn-outline-danger remove-detail-row">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        </div>
                                                        <label class="form-label">Câu/đoạn cần highlight</label>
                                                        <textarea name="parts[{{ $partIndex }}][details][{{ $detailIndex }}][original]"
                                                            data-name="original" class="form-control mb-3" rows="2"
                                                            placeholder="Nhập đúng đoạn trong transcript để học sinh thấy highlight đỏ">{{ $detail['original'] ?? '' }}</textarea>

                                                        <label class="form-label">Giải thích lỗi</label>
                                                        <textarea name="parts[{{ $partIndex }}][details][{{ $detailIndex }}][explanation]"
                                                            data-name="explanation" class="form-control mb-3" rows="3"
                                                            placeholder="Vì sao phần nói này cần sửa?">{{ $detail['explanation'] ?? '' }}</textarea>

                                                        <label class="form-label">Cách sửa</label>
                                                        <textarea name="parts[{{ $partIndex }}][details][{{ $detailIndex }}][correction]"
                                                            data-name="correction" class="form-control" rows="2"
                                                            placeholder="Gợi ý cách nói tốt hơn">{{ $detail['correction'] ?? '' }}</textarea>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </section>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="speaking-admin-actions">
                <a href="{{ route('admin.speaking-submissions.index') }}" class="btn btn-outline-secondary">Hủy</a>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i>Lưu kết quả chấm
                </button>
            </div>
        </form>
    </div>

    <template id="detail-row-template">
        <div class="detail-row speaking-detail-card">
            <div class="speaking-detail-card-header">
                <div class="detail-row-title">Lỗi</div>
                <button type="button" class="btn btn-sm btn-outline-danger remove-detail-row">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
            <label class="form-label">Câu/đoạn cần highlight</label>
            <textarea data-name="original" class="form-control mb-3" rows="2"
                placeholder="Nhập đúng đoạn trong transcript để học sinh thấy highlight đỏ"></textarea>

            <label class="form-label">Giải thích lỗi</label>
            <textarea data-name="explanation" class="form-control mb-3" rows="3"
                placeholder="Vì sao phần nói này cần sửa?"></textarea>

            <label class="form-label">Cách sửa</label>
            <textarea data-name="correction" class="form-control" rows="2"
                placeholder="Gợi ý cách nói tốt hơn"></textarea>
        </div>
    </template>

    @push('styles')
        <style>
            .speaking-admin-dashboard,
            .speaking-admin-panel,
            .speaking-task-card {
                border: 1px solid #e2e8f0;
                border-radius: 12px;
                background: #ffffff;
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1), 0 1px 2px rgba(15, 23, 42, 0.06);
            }

            .speaking-admin-dashboard {
                padding: 16px;
            }

            .speaking-admin-score-grid {
                display: grid;
                grid-template-columns: minmax(180px, 220px) minmax(260px, 1fr) minmax(320px, 1.2fr);
                gap: 16px;
                align-items: stretch;
            }

            .speaking-admin-score-card,
            .speaking-admin-formula-card,
            .speaking-admin-note-card,
            .speaking-admin-summary-card {
                min-width: 0;
                border-radius: 10px;
            }

            .speaking-admin-score-card {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 6px;
                min-height: 132px;
                border: 1px solid #dbeafe;
                background: #eff6ff;
                color: #2563eb;
                text-align: center;
            }

            .speaking-admin-score-card span,
            .speaking-task-score-total span {
                font-size: 14px;
                font-weight: 600;
            }

            .speaking-admin-score-card strong,
            .speaking-task-score-total strong {
                font-size: 42px;
                font-weight: 800;
                line-height: 1;
            }

            .speaking-admin-score-card small,
            .speaking-task-score-total small {
                color: #4b5563;
                font-size: 12px;
                font-weight: 600;
            }

            .speaking-admin-formula-card {
                padding: 16px;
                border: 1px solid #e2e8f0;
                background: #f8fafc;
            }

            .speaking-admin-formula-title {
                margin-bottom: 8px;
                color: #0f172a;
                font-size: 15px;
                font-weight: 800;
            }

            .speaking-admin-formula-card p {
                margin: 0 0 6px;
                color: #4b5563;
                font-size: 14px;
                line-height: 1.55;
            }

            .speaking-admin-note-card,
            .speaking-admin-summary-card {
                padding: 14px 16px;
                border: 1px solid #dbeafe;
                background: #eff6ff;
            }

            .speaking-grade-sticky {
                position: sticky;
                top: 96px;
            }

            .speaking-admin-panel {
                overflow: hidden;
            }

            .speaking-admin-panel-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 16px;
                padding: 16px 18px;
                border-bottom: 1px solid #e2e8f0;
                background: #f8fafc;
            }

            .speaking-admin-panel-actions {
                display: flex;
                flex: 0 0 auto;
                align-items: center;
                gap: 8px;
            }

            .speaking-admin-panel-header h2 {
                margin: 0 0 4px;
                color: #0f172a;
                font-size: 18px;
                font-weight: 800;
            }

            .speaking-admin-panel-header p,
            .speaking-essay-meta {
                margin: 0;
                color: #64748b;
                font-size: 13px;
                font-weight: 600;
            }

            .speaking-admin-panel-header span {
                display: inline-flex;
                align-items: center;
                min-height: 30px;
                padding: 4px 10px;
                border: 1px solid #dbeafe;
                border-radius: 999px;
                background: #eff6ff;
                color: #045cce;
                font-size: 13px;
                font-weight: 700;
                white-space: nowrap;
            }

            .speaking-preview-content {
                padding: 16px 18px 18px;
            }

            .speaking-essay-meta {
                display: flex;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 10px;
            }

            .speaking-essay-label {
                margin: 16px 0 8px;
                color: #0f172a;
                font-size: 14px;
                font-weight: 800;
            }

            .speaking-essay-preview,
            .speaking-prompt-preview,
            .speaking-note-card {
                padding: 14px 16px;
                border-radius: 12px;
                background: #f8fafc;
                color: #1f2937;
                font-size: 14px;
                line-height: 1.7;
            }

            .speaking-prompt-preview {
                background: #ffffff;
                color: #0a0a0a;
                font-weight: 700;
                white-space: pre-wrap;
            }

            .speaking-question-answer-list {
                display: flex;
                flex-direction: column;
                gap: 12px;
            }

            .speaking-question-answer-card {
                display: grid;
                grid-template-columns: 28px minmax(0, 1fr);
                gap: 8px;
                padding: 12px 14px;
                border: 1px solid #dbeafe;
                border-radius: 10px;
                background: #ffffff;
            }

            .speaking-question-number,
            .speaking-question-prompt {
                color: #0f172a;
                font-size: 14px;
                font-weight: 800;
                line-height: 1.6;
            }

            .speaking-question-transcript {
                margin-top: 8px;
                padding: 10px 12px;
                border-left: 3px solid #60a5fa;
                border-radius: 8px;
                background: #eff6ff;
                color: #1f2937;
                font-size: 14px;
                font-style: italic;
                font-weight: 600;
                line-height: 1.7;
                white-space: pre-wrap;
            }

            .speaking-question-transcript.is-empty {
                color: #64748b;
                font-weight: 500;
            }

            .speaking-student-transcript-preview {
                border: 1px solid #bfdbfe;
                background: #eff6ff;
                white-space: pre-wrap;
            }

            .speaking-student-transcript-preview.is-empty {
                color: #64748b;
                font-style: italic;
            }

            .speaking-prompt-preview p {
                margin: 0 0 8px;
            }

            .speaking-prompt-preview p:last-child {
                margin-bottom: 0;
            }

            .speaking-note-list {
                display: flex;
                flex-direction: column;
                gap: 10px;
            }

            .speaking-audio-list {
                display: flex;
                flex-direction: column;
                gap: 10px;
            }

            .speaking-audio-card {
                padding: 12px;
                border: 1px solid #dbeafe;
                border-radius: 12px;
                background: #ffffff;
            }

            .speaking-audio-title {
                display: flex;
                align-items: center;
                gap: 4px;
                margin-bottom: 8px;
                color: #0537a5;
                font-size: 13px;
                font-weight: 800;
            }

            .speaking-audio-title span {
                overflow: hidden;
                color: #64748b;
                font-weight: 600;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .speaking-audio-card audio {
                width: 100%;
                height: 38px;
            }

            .speaking-note-card {
                border: 1px solid #dbeafe;
                background: #ffffff;
            }

            .speaking-note-title {
                margin-bottom: 4px;
                color: #0537a5;
                font-weight: 800;
            }

            .speaking-part-tabs {
                gap: 8px;
                margin-bottom: 12px;
                padding: 8px;
                border: 1px solid #e2e8f0;
                border-radius: 10px;
                background: #f8fafc;
            }

            .speaking-part-tabs .nav-link {
                min-width: 130px;
                border: 1px solid transparent;
                border-radius: 8px;
                color: #4b5563;
                font-weight: 700;
            }

            .speaking-part-tabs .nav-link.active {
                border-color: #dbeafe;
                background: #ffffff;
                color: #045cce;
                box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
            }

            .speaking-task-card {
                overflow: hidden;
            }

            .speaking-task-card-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 16px;
                padding: 16px 18px;
                border-bottom: 1px solid #dbeafe;
                background: rgba(4, 92, 206, 0.07);
            }

            .speaking-task-card-header span {
                display: block;
                margin-bottom: 2px;
                color: #045cce;
                font-size: 13px;
                font-weight: 800;
            }

            .speaking-task-card-header h2 {
                margin: 0;
                color: #0537a5;
                font-size: 18px;
                font-weight: 800;
            }

            .speaking-task-score-grid {
                display: grid;
                grid-template-columns: minmax(150px, 180px) repeat(4, minmax(0, 1fr));
                gap: 12px;
                padding: 16px 18px;
                border-bottom: 1px solid #e2e8f0;
            }

            .speaking-task-score-total,
            .speaking-score-field {
                min-width: 0;
                border: 1px solid #e2e8f0;
                border-radius: 10px;
                background: #ffffff;
            }

            .speaking-task-score-total {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 5px;
                min-height: 104px;
                border-color: #dbeafe;
                background: #eff6ff;
                color: #2563eb;
                text-align: center;
            }

            .speaking-score-field {
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                gap: 10px;
                min-height: 104px;
                margin: 0;
                padding: 12px;
                background: #f8fafc;
            }

            .speaking-score-field span {
                color: #1f2937;
                font-size: 14px;
                font-weight: 800;
                line-height: 1.2;
            }

            .speaking-score-field input {
                height: 42px;
                font-size: 18px;
                font-weight: 800;
                text-align: center;
            }

            .speaking-grade-section {
                padding: 18px;
                border-bottom: 1px solid #e2e8f0;
            }

            .speaking-grade-section:last-child {
                border-bottom: 0;
            }

            .speaking-grade-section-header {
                margin-bottom: 14px;
                padding: 14px 16px;
                border-radius: 8px;
                background: rgba(4, 92, 206, 0.07);
                color: #0537a5;
            }

            .speaking-grade-section-header span {
                display: block;
                font-size: 16px;
                font-weight: 800;
            }

            .speaking-grade-section-header small {
                display: block;
                margin-top: 3px;
                color: #4b5563;
                font-weight: 600;
            }

            .speaking-grade-section-header--detail,
            .speaking-grade-section-header--collapsible {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
            }

            .speaking-grade-section-actions {
                display: flex;
                align-items: center;
                gap: 8px;
            }

            .speaking-section-toggle {
                display: inline-flex;
                flex: 0 0 34px;
                align-items: center;
                justify-content: center;
                width: 34px;
                height: 34px;
                padding: 0;
                border: 1px solid #bfdbfe;
                border-radius: 8px;
                background: #ffffff;
                color: #045cce;
            }

            .speaking-grade-section.is-collapsed .speaking-grade-section-header {
                margin-bottom: 0;
            }

            .speaking-grade-section.is-collapsed .speaking-grade-section-body {
                display: none;
            }

            .speaking-transcribe-button {
                flex: 0 0 auto;
            }

            .speaking-criteria-list,
            .speaking-detail-list {
                display: flex;
                flex-direction: column;
                gap: 12px;
            }

            .speaking-criterion-card {
                overflow: hidden;
                border: 1px solid #e2e8f0;
                border-radius: 10px;
                background: #ffffff;
            }

            .speaking-criterion-card h3 {
                margin: 0;
                padding: 12px 14px;
                border-bottom: 1px solid #e2e8f0;
                background: rgba(249, 250, 251, 0.8);
                color: #0f172a;
                font-size: 15px;
                font-weight: 800;
            }

            .speaking-criterion-card .row {
                padding: 14px;
            }

            .speaking-detail-card {
                padding: 14px;
                border: 1px solid #e2e8f0;
                border-radius: 10px;
                background: #f8fafc;
            }

            .speaking-detail-card-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 12px;
            }

            .detail-row-title {
                color: #0f172a;
                font-size: 15px;
                font-weight: 800;
            }

            .speaking-admin-actions {
                position: sticky;
                bottom: 0;
                z-index: 2;
                display: flex;
                justify-content: flex-end;
                gap: 8px;
                margin-top: 18px;
                padding: 14px 0 0;
                background: linear-gradient(to bottom, rgba(255, 255, 255, 0), #ffffff 32%);
            }

            @media (max-width: 1199.98px) {
                .speaking-admin-score-grid {
                    grid-template-columns: 1fr;
                }

                .speaking-grade-sticky {
                    position: static;
                }

                .speaking-task-score-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (max-width: 767.98px) {
                .speaking-task-score-grid {
                    grid-template-columns: 1fr;
                }

                .speaking-grade-section-header--detail,
                .speaking-task-card-header,
                .speaking-admin-panel-header {
                    align-items: flex-start;
                    flex-direction: column;
                }

                .speaking-admin-panel-actions {
                    align-items: stretch;
                    flex-direction: column;
                    width: 100%;
                }

                .speaking-transcribe-button {
                    width: 100%;
                }
            }
        </style>
    @endpush

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const template = document.getElementById('detail-row-template');
                const transcribeUrl = @json(route('admin.speaking-submissions.transcribe', $submission));
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                const formatBand = (value) => Number.isFinite(value) ? value.toFixed(1) : '-';
                const formatRaw = (value) => Number.isFinite(value) ? `Raw ${value.toFixed(4)}` : 'Chưa đủ 4 tiêu chí';
                const roundIeltsBand = (score) => {
                    const safeScore = Math.max(0, Math.min(9, score));
                    const base = Math.floor(safeScore);
                    const fraction = safeScore - base;

                    if (fraction < 0.25) return base;
                    if (fraction < 0.75) return Math.min(9, base + 0.5);
                    return Math.min(9, base + 1);
                };

                const calculatePartScore = (partCard) => {
                    const inputs = Array.from(partCard.querySelectorAll('.speaking-score-input'));
                    const scores = inputs
                        .map((input) => Number.parseFloat(input.value))
                        .filter((value) => Number.isFinite(value));
                    const scoreValue = partCard.querySelector('.part-score-value');
                    const rawValue = partCard.querySelector('.part-raw-score');

                    if (scores.length !== inputs.length || scores.length === 0) {
                        if (scoreValue) scoreValue.textContent = '-';
                        if (rawValue) rawValue.textContent = 'Chưa đủ 4 tiêu chí';
                        return null;
                    }

                    const rawScore = scores.reduce((sum, value) => sum + value, 0) / scores.length;
                    const roundedScore = roundIeltsBand(rawScore);

                    if (scoreValue) scoreValue.textContent = formatBand(roundedScore);
                    if (rawValue) rawValue.textContent = formatRaw(rawScore);

                    return rawScore;
                };

                const calculateOverallScore = () => {
                    const partScores = Array.from(document.querySelectorAll('[data-part-card]'))
                        .map(calculatePartScore)
                        .filter((value) => Number.isFinite(value));
                    const scorePreview = document.querySelector('[data-overall-score-preview]');
                    const rawPreview = document.querySelector('[data-overall-raw-preview]');

                    if (partScores.length === 0) {
                        if (scorePreview) scorePreview.textContent = '-';
                        if (rawPreview) rawPreview.textContent = 'Tự tính khi nhập điểm';
                        return;
                    }

                    const rawOverall = partScores.reduce((sum, value) => sum + value, 0) / partScores.length;
                    if (scorePreview) scorePreview.textContent = formatBand(roundIeltsBand(rawOverall));
                    if (rawPreview) rawPreview.textContent = formatRaw(rawOverall);
                };

                const refreshRows = (rowsContainer) => {
                    const partIndex = rowsContainer.dataset.partIndex;
                    rowsContainer.querySelectorAll('.detail-row').forEach((row, detailIndex) => {
                        const title = row.querySelector('.detail-row-title');
                        if (title) title.textContent = `Lỗi #${detailIndex + 1}`;

                        row.querySelectorAll('[data-name]').forEach((field) => {
                            field.name = `parts[${partIndex}][details][${detailIndex}][${field.dataset.name}]`;
                        });
                    });
                };

                document.querySelectorAll('.detail-rows').forEach(refreshRows);
                document.querySelectorAll('.speaking-score-input').forEach((input) => {
                    input.addEventListener('input', calculateOverallScore);
                });
                calculateOverallScore();

                const formatQuestionTranscript = (text) => text ? `"${text}"` : 'Chưa có transcript.';

                const setQuestionTranscript = (card, text) => {
                    const transcript = card?.querySelector('[data-question-transcript]');
                    if (!transcript) return;

                    const value = String(text || '').trim();
                    transcript.textContent = formatQuestionTranscript(value);
                    transcript.classList.toggle('is-empty', value === '');
                };

                const parseQuestionTranscripts = (text) => {
                    const matches = Array.from(String(text || '').matchAll(
                        /(?:^|\n{2,})Question\s+(\d+):\s*\n?([\s\S]*?)(?=\n{2,}Question\s+\d+:|$)/gi
                    ));

                    return matches.reduce((items, match) => {
                        items[Number.parseInt(match[1], 10)] = match[2].trim();
                        return items;
                    }, {});
                };

                const updateQuestionTranscriptPreviews = (partCard, transcriptText, questionTranscripts = null) => {
                    const tabPane = partCard?.closest('.tab-pane');
                    const cards = Array.from(tabPane?.querySelectorAll('[data-question-transcript-card]') || []);
                    if (cards.length === 0) return;

                    if (Array.isArray(questionTranscripts) && questionTranscripts.length > 0) {
                        questionTranscripts.forEach((item, index) => {
                            const questionNumber = item.question_number || index + 1;
                            const card = cards.find((element) => Number(element.dataset.questionNumber) === Number(questionNumber))
                                || cards[index];

                            setQuestionTranscript(card, item.text || '');
                        });
                        return;
                    }

                    const parsed = parseQuestionTranscripts(transcriptText);
                    const parsedNumbers = Object.keys(parsed);

                    if (parsedNumbers.length > 0) {
                        cards.forEach((card) => {
                            const questionNumber = Number(card.dataset.questionNumber);

                            if (parsed[questionNumber] !== undefined) {
                                setQuestionTranscript(card, parsed[questionNumber]);
                            }
                        });
                        return;
                    }

                    if (cards.length === 1) {
                        setQuestionTranscript(cards[0], transcriptText);
                    }
                };

                const updateStudentTranscriptPreview = (transcript) => {
                    const partCard = transcript.closest('[data-part-card]');
                    updateQuestionTranscriptPreviews(partCard, transcript.value);

                    const tabPane = transcript.closest('.tab-pane');
                    const preview = tabPane?.querySelector('[data-student-transcript-preview]');
                    if (!preview) return;

                    const text = transcript.value.trim();
                    const emptyText = preview.dataset.emptyText || 'Chưa có transcript.';
                    preview.textContent = text || emptyText;
                    preview.classList.toggle('is-empty', text === '');
                };

                document.querySelectorAll('textarea[name$="[transcript]"]').forEach((transcript) => {
                    transcript.addEventListener('input', () => updateStudentTranscriptPreview(transcript));
                    updateStudentTranscriptPreview(transcript);
                });

                const transcribeAudio = async (button) => {
                    const tabPane = button.closest('.tab-pane');
                    const partCard = button.closest('[data-part-card]') || tabPane?.querySelector('[data-part-card]');
                    const transcript = partCard?.querySelector('textarea[name$="[transcript]"]');

                    if (!partCard || !transcript || !button.dataset.partKey) return;

                    if (
                        transcript.value.trim() !== '' &&
                        !window.confirm('Transcript hiện tại sẽ bị thay bằng nội dung tạo từ audio. Bạn muốn tiếp tục?')
                    ) {
                        return;
                    }

                    const originalHtml = button.dataset.originalHtml || button.innerHTML;
                    button.dataset.originalHtml = originalHtml;
                    button.disabled = true;
                    button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Đang tạo...';

                    try {
                        const response = await fetch(transcribeUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken || '',
                            },
                            body: JSON.stringify({
                                part_key: button.dataset.partKey,
                            }),
                        });
                        const payload = await response.json().catch(() => ({}));

                        if (!response.ok || !payload.success) {
                            throw new Error(payload.message || 'Không tạo được transcript từ audio.');
                        }

                        transcript.value = payload.text || '';
                        updateQuestionTranscriptPreviews(partCard, transcript.value, payload.question_transcripts || []);
                        transcript.dispatchEvent(new Event('input', { bubbles: true }));
                    } catch (error) {
                        window.alert(error.message || 'Không tạo được transcript từ audio.');
                    } finally {
                        button.disabled = false;
                        button.innerHTML = originalHtml;
                    }
                };

                document.addEventListener('click', function (event) {
                    const transcribeButton = event.target.closest('[data-transcribe-audio]');
                    if (transcribeButton) {
                        transcribeAudio(transcribeButton);
                        return;
                    }

                    const toggleButton = event.target.closest('.toggle-grade-section');
                    if (toggleButton) {
                        const section = toggleButton.closest('.speaking-grade-section');
                        const isCollapsed = section.classList.toggle('is-collapsed');
                        const icon = toggleButton.querySelector('i');

                        toggleButton.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
                        toggleButton.setAttribute(
                            'aria-label',
                            isCollapsed ? 'Mở rộng phần chấm' : 'Thu gọn phần chấm'
                        );
                        toggleButton.title = isCollapsed ? 'Mở rộng' : 'Thu gọn';

                        if (icon) {
                            icon.classList.toggle('bi-chevron-up', !isCollapsed);
                            icon.classList.toggle('bi-chevron-down', isCollapsed);
                        }
                        return;
                    }

                    const addButton = event.target.closest('.add-detail-row');
                    if (addButton) {
                        const rowsContainer = document.querySelector(`.detail-rows[data-part-index="${addButton.dataset.partIndex}"]`);
                        const clone = template.content.firstElementChild.cloneNode(true);
                        rowsContainer.appendChild(clone);
                        refreshRows(rowsContainer);
                        return;
                    }

                    const removeButton = event.target.closest('.remove-detail-row');
                    if (!removeButton) return;

                    const rowsContainer = removeButton.closest('.detail-rows');
                    const rows = rowsContainer.querySelectorAll('.detail-row');
                    if (rows.length === 1) {
                        removeButton.closest('.detail-row').querySelectorAll('textarea').forEach((textarea) => {
                            textarea.value = '';
                        });
                        return;
                    }

                    removeButton.closest('.detail-row').remove();
                    refreshRows(rowsContainer);
                });
            });
        </script>
    @endpush
@endsection
