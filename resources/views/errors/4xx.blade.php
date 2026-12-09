{{-- Codes 4xx sans vue dédiée. --}}
@extends('errors::minimal')

@section('title', __('ytd.http_errors.4xx'))
@section('code', (string) $exception->getStatusCode())
@section('message', __('ytd.http_errors.4xx'))
