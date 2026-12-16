@extends('layouts.app')
@section('title','Ticket #'.$ticket->id)
@section('content')
<div class="mb-5"><a class="action-link" href="{{ route('agent.support') }}"><x-icon name="chevron-left"/>Back to Support Tickets</a></div>
@php($admin = false)
@php($replyRoute = 'agent.support.reply')
@include('support._detail')
@endsection
