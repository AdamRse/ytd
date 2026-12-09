{{-- Codes 5xx sans vue dédiée. --}}
@extends('errors::minimal')

@section('title', __('ytd.http_errors.5xx'))
@section('code', (string) $exception->getStatusCode())
@section('message', __('ytd.http_errors.5xx'))
