<form id="skillImportPreviewForm" action="{{ route('admin.skills.import.preview', $skill) }}" method="POST"
    enctype="multipart/form-data">
    @csrf
</form>

<form id="skillImportConfirmForm" action="{{ route('admin.skills.import.confirm', $skill) }}" method="POST">
    @csrf
</form>
