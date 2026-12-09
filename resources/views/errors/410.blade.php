{{-- Fichier expiré ou supprimé (GET /downloads/{id}/file) : message de l'application. --}}
@extends('errors::minimal')

@section('title', __('ytd.http_errors.gone'))
@section('code', '410')
@section('message', $exception->getMessage() ?: __('ytd.errors.expired'))
