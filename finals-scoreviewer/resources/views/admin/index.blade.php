@extends('admin.layout')
@section('title', 'Exam scores')

@section('content')
    <div class="heading">
        <h1>Exam scores</h1>
        <a class="button primary" href="{{ route('admin.scores.create') }}">Add score</a>
    </div>

    <nav class="departments" aria-label="Filter by department">
        <a class="department" href="{{ route('admin.index') }}"
           @if (! $searching && ! request()->query('department')) aria-current="page" @endif>
            <span>All departments</span><strong>{{ $counts->sum() }}</strong>
        </a>
        @foreach ($classes as $code => $name)
            <a class="department" href="{{ route('admin.index', ['department' => $code]) }}"
               @if (! $searching && request()->query('department') === $code) aria-current="page" @endif>
                <span>{{ $name }}</span><strong>{{ $counts->get($code, 0) }}</strong>
            </a>
        @endforeach
    </nav>

    @if (config('app.student_access_code_required'))
        <section class="panel" aria-labelledby="access-heading">
            <div class="heading">
                <div>
                    <h2 id="access-heading">Student access codes</h2>
                    <p class="help">Download new codes by class. Share each code privately with its student.</p>
                </div>
                <form class="search" method="post" action="{{ route('admin.scores.access.issue') }}">
                    @csrf
                    <label for="access-department" class="visually-hidden">Class for access codes</label>
                    <select id="access-department" name="department" required>
                        <option value="">Select a class</option>
                        @foreach ($classes as $code => $name)
                            <option value="{{ $code }}" @selected(request()->query('department') === $code)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <button class="button" type="submit">Download new codes</button>
                </form>
            </div>
        </section>
    @endif

    <section class="panel records" aria-labelledby="records-heading">
        <div class="heading">
            <h2 id="records-heading">{{ $searching ? 'Search results' : 'Student scores' }}</h2>
            <form class="search" method="post" action="{{ route('admin.scores.search') }}" autocomplete="off">
                @csrf
                <label class="visually-hidden" for="search-id">Exact Student ID</label>
                <input id="search-id" type="search" name="student_id" placeholder="Search exact Student ID" maxlength="40" required>
                <button class="button" type="submit">Search</button>
            </form>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Student ID</th>
                        <th scope="col">Department</th>
                        <th scope="col">Written exam</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($scores as $score)
                        <tr>
                            <td class="masked-id">{{ $score->maskedStudentId() }}</td>
                            <td>{{ $classes[$score->department] ?? $score->department }}</td>
                            <td><strong>{{ $score->written_score }}</strong><span class="muted"> / 50</span></td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('admin.scores.edit', $score) }}">Edit</a>
                                    <details>
                                        <summary>Delete</summary>
                                        <form class="delete-form" method="post" action="{{ route('admin.scores.destroy', $score) }}">
                                            @csrf
                                            @method('DELETE')
                                            <p>Delete this score permanently?</p>
                                            <button class="button danger" type="submit">Confirm delete</button>
                                        </form>
                                    </details>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="4">No matching scores.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($searching)
            <p class="table-footer"><a href="{{ route('admin.index') }}">Clear search</a></p>
        @elseif ($scores->hasPages())
            <nav class="pagination" aria-label="Score pages">
                <span>Showing {{ $scores->firstItem() }}–{{ $scores->lastItem() }} of {{ $scores->total() }}</span>
                <div>
                    @if ($scores->previousPageUrl())
                        <a class="button" href="{{ $scores->previousPageUrl() }}">Previous</a>
                    @endif
                    @if ($scores->nextPageUrl())
                        <a class="button" href="{{ $scores->nextPageUrl() }}">Next</a>
                    @endif
                </div>
            </nav>
        @endif
    </section>
@endsection
