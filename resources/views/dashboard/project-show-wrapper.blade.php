@extends('layouts.dashboard')

@section('title', $project->title)
@section('page_title', $project->title)
@section('main_class', 'flex flex-col overflow-hidden')
@section('focus_mode', '1')

@section('content')
    <livewire:project-detail :project="$project" />
@endsection
