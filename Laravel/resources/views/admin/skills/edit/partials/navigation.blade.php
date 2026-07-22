                <!-- Sidebar Navigation -->
                <div class="col-lg-3 col-12 quiz-navigation-col">
                    <div class="card quiz-navigation-card">
                        <div class="card-header bg-primary text-white">
                            <h6 class="mb-0"><i class="bi bi-list-ul me-2"></i>Navigation</h6>
                        </div>
                        <div class="card-body p-0">
                            <div id="sectionNavigation" class="list-group list-group-flush">

                                @foreach ($skill->sections as $index => $section)
                                    <div class="section-nav-item">
                                        <a href="#section-{{ $index }}"
                                            class="list-group-item list-group-item-action">
                                            <i class="bi bi-file-text me-2"></i>{{ $sectionLabel }} {{ $index + 1 }}
                                        </a>

                                        @if ($skill->isWriting())
                                            {{-- Writing: Direct questions without groups --}}
                                            @if ($section->questions->count() > 0)
                                                <div class="ps-3">
                                                    @foreach ($section->questions as $qIndex => $question)
                                                        <a href="#direct-question-{{ $index }}-{{ $qIndex }}"
                                                            class="list-group-item list-group-item-action small text-muted py-1">
                                                            <i class="bi bi-question-circle me-2"></i>Question
                                                            {{ $qIndex + 1 }}
                                                        </a>
                                                    @endforeach
                                                </div>
                                            @endif
                                        @else
                                            {{-- Listening/Reading/Speaking: Questions grouped --}}
                                            @if ($section->questionGroups->count() > 0)
                                                <div class="ps-3">
                                                    @foreach ($section->questionGroups as $gIndex => $group)
                                                        <div>
                                                            <a href="#group-{{ $index }}-{{ $gIndex }}"
                                                                class="list-group-item list-group-item-action small">
                                                                <i class="bi bi-diagram-3 me-2"></i>{{ $groupLabel }}
                                                                {{ $gIndex + 1 }}
                                                            </a>
                                                            @if ($group->questions->count() > 0)
                                                                <div class="ps-3">
                                                                    @foreach ($group->questions as $qIndex => $question)
                                                                        <a href="#question-{{ $index }}-{{ $gIndex }}-{{ $qIndex }}"
                                                                            class="list-group-item list-group-item-action small text-muted py-1">
                                                                            <i
                                                                                class="bi bi-question-circle me-2"></i>Question
                                                                            {{ $qIndex + 1 }}
                                                                        </a>
                                                                    @endforeach
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
