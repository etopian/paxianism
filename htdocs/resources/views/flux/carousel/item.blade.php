{{-- One slide of the app's OWN carousel
     (`resources/views/flux/carousel.blade.php`).

     A `<li>` of the carousel's `<ul>` viewport: `shrink-0` keeps
     the slide from being squeezed by the flex row, `snap-start`
     makes the scroll snap land on it. The slide's WIDTH is the
     caller's decision -- pass width classes on the component
     (`class="w-40 sm:w-44"`); the content fills it. --}}
<li
    {{ $attributes->merge(['class' => 'shrink-0 snap-start']) }}
    data-flux-carousel-item
>
    {{ $slot }}
</li>
