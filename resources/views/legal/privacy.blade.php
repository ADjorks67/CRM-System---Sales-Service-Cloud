@extends('legal.layout')

@section('title', 'Privacy Policy')
@section('eyebrow', 'Legal')
@section('heading', 'Privacy Policy')

@section('sections')
    @include('legal.sections.privacy.01-who-we-are')
    @include('legal.sections.privacy.02-data-we-collect')
    @include('legal.sections.privacy.03-how-we-use')
    @include('legal.sections.privacy.04-shops-are-controllers')
    @include('legal.sections.privacy.05-who-sees')
    @include('legal.sections.privacy.06-retention')
    @include('legal.sections.privacy.07-your-rights')
    @include('legal.sections.privacy.08-security')
    @include('legal.sections.privacy.09-changes')
@endsection
