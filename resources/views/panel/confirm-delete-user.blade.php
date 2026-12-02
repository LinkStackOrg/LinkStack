@extends('layouts.sidebar')

@section('content')
<div class="container-fluid content-inner mt-n5 py-0">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card rounded">
                <div class="card-body">
                    <h2>{{ __('messages.confirm.delete.user') }}</h2>
                    <p>{{ $user->name }} ({{ $user->email }})</p>
                    <form action="{{ route('deleteUser', $user->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-danger">{{ __('messages.Delete User') }}</button>
                        <a href="{{ route('showUsers') }}" class="btn btn-secondary">{{ __('messages.Cancel') }}</a>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
