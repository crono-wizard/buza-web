@extends('layouts.ticket')

@section('content')
    @foreach ($documents as $document)
        <article @class(['ticket', 'ticket--80' => $document->paperWidth === 80, 'ticket--58' => $document->paperWidth !== 80])>
            @foreach ($document->blocks as $block)
                @switch($block->type)
                    @case(\App\Data\TicketBlock::LOGO)
                        <img src="{{ asset('images/logo.jpg') }}" alt="BUZA" class="ticket__logo">
                        @break
                    @case(\App\Data\TicketBlock::SEPARATOR)
                        <p class="ticket__line ticket__separator">{{ str_repeat($block->text, $document->columns()) }}</p>
                        @break
                    @case(\App\Data\TicketBlock::ROW)
                        <p @class(['ticket__line ticket__row', 'ticket__bold' => $block->bold])><span>{{ $block->text }}</span><span>{{ $block->right }}</span></p>
                        @break
                    @default
                        <p @class(['ticket__line', 'ticket__center' => $block->center, 'ticket__bold' => $block->bold])>{{ $block->text }}</p>
                @endswitch
            @endforeach
        </article>
    @endforeach
@endsection
