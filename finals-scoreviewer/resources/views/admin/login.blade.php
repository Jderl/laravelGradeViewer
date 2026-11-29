@extends('admin.layout')
@section('title', 'Admin sign-in')

@section('content')
    <section class="panel narrow">
        <h1>Admin sign-in</h1>
        <form class="stack" method="post" action="{{ route('admin.login') }}">
            @csrf
            <div>
                <label for="email">Email</label>
                <input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required>
            </div>
            <div>
                <label for="password">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required>
            </div>
            <button class="button primary" type="submit">Sign in</button>
        </form>
    </section>
@endsection
