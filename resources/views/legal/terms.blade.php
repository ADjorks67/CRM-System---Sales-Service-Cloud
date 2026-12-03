@extends('legal.layout')

@section('title', 'Terms of Use')
@section('eyebrow', 'Legal')
@section('heading', 'Terms of Use')

@section('sections')
    @include('legal.sections.terms.01-acceptance')
    @include('legal.sections.terms.02-the-service')
    @include('legal.sections.terms.03-shop-accounts')
    @include('legal.sections.terms.04-billing')
    @include('legal.sections.terms.05-customer-data')
    @include('legal.sections.terms.06-acceptable-use')
    @include('legal.sections.terms.07-availability-liability')
    @include('legal.sections.terms.08-changes')
@endsection
