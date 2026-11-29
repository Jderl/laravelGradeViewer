<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Finals ScoreViewer | LSPU</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
          integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="{{ asset('scoreviewer.css') }}">
</head>
<body>
    <header class="site-header">
        <div class="shell">
            <div class="university">Laguna State Polytechnic University</div>
            <p>Academic Year 2026–2027 · First Semester</p>
        </div>
    </header>

    <main class="shell content">
        <h1>Finals ScoreViewer</h1>
        <p class="secondary">View your written exam score.</p>

        @if ($score !== null)
            <section class="score-panel" aria-labelledby="result-heading">
                <h2 id="result-heading">Written exam score</h2>
                <p class="secondary">{{ $classes[$score->department] }}</p>
                <p class="score-value">{{ $score->written_score }} <span>/ 50</span></p>
                <a class="btn btn-outline-primary w-100" href="{{ route('scores.show') }}">Exit</a>
            </section>
        @else
            <section class="score-panel" aria-label="Score lookup">
                @if ($message)
                    <p class="alert alert-warning" role="alert">{{ $message }}</p>
                @endif

                <form method="post" action="{{ route('scores.lookup') }}" autocomplete="off">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="department">Class</label>
                        <select class="form-select" id="department" name="department" required>
                            <option value="" @selected($department === null) disabled>Select your class</option>
                            @foreach ($classes as $value => $label)
                                <option value="{{ $value }}" @selected($department === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="student_id">Student ID</label>
                        <input class="form-control" type="password" id="student_id" name="student_id"
                               placeholder="0000-1234" maxlength="40" spellcheck="false" autocomplete="off"
                               aria-describedby="student-id-help" required>
                        <div class="form-text" id="student-id-help">Enter the original ID, including any leading zeros and hyphens.</div>
                    </div>
                    @if ($requiresAccessCode)
                        <div class="mb-4">
                            <label class="form-label" for="access_code">Personal access code</label>
                            <input class="form-control" type="password" id="access_code" name="access_code"
                                   maxlength="27" autocomplete="off" spellcheck="false"
                                   aria-describedby="access-code-help" required>
                            <div class="form-text" id="access-code-help">Use the code your administrator gave you.</div>
                        </div>
                    @endif
                    <button class="btn btn-primary w-100" type="submit">View my score</button>
                </form>
            </section>
        @endif
    </main>
</body>
</html>
