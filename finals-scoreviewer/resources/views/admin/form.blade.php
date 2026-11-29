@extends('admin.layout')
@section('title', $score->exists ? 'Edit score' : 'Add score')

@section('content')
    <section class="panel narrow">
        <h1>{{ $score->exists ? 'Edit score' : 'Add score' }}</h1>
        <form class="stack" method="post"
              action="{{ $score->exists ? route('admin.scores.update', $score) : route('admin.scores.store') }}"
              autocomplete="off">
            @csrf
            @if ($score->exists)
                @method('PUT')
            @endif
            <div>
                <label for="department">Department</label>
                <select id="department" name="department" required>
                    <option value="">Select a department</option>
                    @foreach ($classes as $code => $name)
                        <option value="{{ $code }}" @selected(old('department', $score->department) === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="student_id">Student ID</label>
                <input id="student_id" name="student_id" type="password" maxlength="40"
                       autocomplete="off" @if ($score->exists) aria-describedby="keep-id" @else required @endif>
                @if ($score->exists)
                    <p class="help" id="keep-id">Current ID {{ $score->maskedStudentId() }}. Leave blank to keep it.</p>
                @endif
            </div>
            <div>
                <label for="written_score">Written exam score out of 50</label>
                <input id="written_score" name="written_score" type="number" min="0" max="50" step="1"
                       value="{{ old('written_score', $score->written_score) }}" required>
            </div>
            <div class="form-actions">
                <button class="button primary" type="submit">Save score</button>
                <a class="button" href="{{ route('admin.index') }}">Cancel</a>
            </div>
        </form>
    </section>
    @if ($score->exists && config('app.student_access_code_required'))
        <section class="panel narrow" aria-labelledby="access-heading">
            <h2 id="access-heading">Personal access code</h2>
            <p class="help">{{ $score->student_access_hash ? 'Issuing a replacement invalidates the current code.' : 'This score has no access code yet.' }}</p>
            <form class="stack" method="post" action="{{ route('admin.scores.access.rotate', $score) }}">
                @csrf
                <button class="button" type="submit">{{ $score->student_access_hash ? 'Replace and download code' : 'Issue and download code' }}</button>
            </form>
        </section>
    @endif
@endsection
