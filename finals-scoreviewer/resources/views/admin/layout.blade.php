<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title') | ScoreViewer</title>
    <link rel="stylesheet" href="{{ asset('admin.css') }}">
</head>
<body>
    <header class="topbar">
        <div class="container topbar-inner">
            <a class="brand" href="{{ route('admin.index') }}">ScoreViewer <span>Admin</span></a>
            <nav aria-label="Main navigation">
                <a href="{{ route('scores.show') }}">Student lookup</a>
                @can('manage-scores')
                    <form method="post" action="{{ route('admin.logout') }}">
                        @csrf
                        <button class="text-button" type="submit">Sign out</button>
                    </form>
                @endcan
            </nav>
        </div>
    </header>

    <main class="container main">
        @if (session('status'))
            <p class="notice" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <ul class="notice error" role="alert">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
        @yield('content')
    </main>
</body>
</html>
