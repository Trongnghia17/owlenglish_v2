<div class="container-fluid p-4">
    @include('admin.skills.edit.partials.header')

    <form action="{{ route('admin.skills.update', $skill) }}" method="POST" id="skillForm"
        enctype="multipart/form-data">
        @csrf
        @method('PUT')

        @php
            $sectionLabel = $skill->isSpeaking() ? 'Part' : 'Section';
            $groupLabel = $skill->isSpeaking() ? 'Topic' : 'Question Group';
            $groupPluralLabel = $skill->isSpeaking() ? 'Topics' : 'Question Groups';
        @endphp

        <div class="row">
            @include('admin.skills.edit.partials.quiz-info')
            @include('admin.skills.edit.partials.navigation')

            <div class="col-lg-9 col-12">
                @include('admin.skills.edit.partials.excel-import')
                @include('admin.skills.edit.partials.sections-builder')
            </div>
        </div>
    </form>

    @include('admin.skills.edit.partials.footer-actions')
    @include('admin.skills.edit.partials.import-forms')
</div>
