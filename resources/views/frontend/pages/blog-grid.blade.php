@extends('frontend.layouts.web')

@section('title', $hero->title ?? 'Blog')

@section('content')
<section class="page-title bg-1">
   <div class="container">
      <div class="columns">
         <div class="column is-12">
            <div class="has-text-centered">
               <h1 class="text-capitalize mb-4 text-lg">{{ $hero->title ?? 'Blog articles' }}</h1>
            </div>
         </div>
      </div>
   </div>
</section>

<section class="section blog-wrap">
    <div class="container">
        <!-- Blog Category Filters -->
        <div class="blog-category-filters mb-5">
            <a href="{{ route('frontend.pages.blog') }}"
               class="blog-category-filter {{ !request()->filled('category') ? 'is-active' : '' }}">
                All Articles
            </a>

            @foreach($categories as $category)
                <a href="{{ route('frontend.pages.blog', ['category' => $category->slug]) }}"
                   class="blog-category-filter {{ request('category') === $category->slug ? 'is-active' : '' }}">
                    {{ $category->name }}
                    <span class="blog-category-count">{{ $category->posts_count }}</span>
                </a>
            @endforeach
        </div>

        <!-- Latest Articles Heading -->
<div class="blog-section-heading">
    <h2>Latest Articles</h2>
    <p>Explore the latest research, news, and updates from BasinEnergy.</p>
</div>

        <!-- Blog Article Cards -->
        <div class="blog-articles">
            @forelse($posts as $post)
                <article class="blog-modern-card">

                    <div class="blog-modern-card-image">
                        <a href="{{ route('frontend.pages.blogSingle', $post->slug) }}">
<img
    src="{{ $post->featured_image ? asset('storage/' . $post->featured_image) : asset('frontend/images/blog/1.jpg') }}"
    alt="{{ $post->title }}"
    loading="lazy"
    onerror="this.onerror=null; this.src='{{ asset('frontend/images/blog/1.jpg') }}';">
                        </a>
                    </div>

                    <div class="blog-modern-card-content">

                        <div class="blog-modern-card-categories">
                            @forelse($post->categories as $category)
                                <span class="blog-modern-category-badge">
                                    {{ $category->name }}
                                </span>
                            @empty
                                <span class="blog-modern-category-badge">
                                    General
                                </span>
                            @endforelse
                        </div>

                        <h2 class="blog-modern-card-title">
                            <a href="{{ route('frontend.pages.blogSingle', $post->slug) }}">
                                {{ $post->title }}
                            </a>
                        </h2>

                        <div class="blog-modern-card-meta">
                            <span>
                                <i class="ti-user"></i>
                                {{ $post->author_name ?? 'Admin' }}
                            </span>

                            <span>
                                <i class="ti-calendar"></i>
                                {{ optional($post->published_at)->format('F d, Y') }}
                            </span>
                        </div>

                        @if($post->excerpt)
<p class="blog-modern-card-excerpt">{{ html_entity_decode(strip_tags($post->excerpt), ENT_QUOTES | ENT_HTML5, 'UTF-8') }}</p>
                            </p>
                        @endif

                        <a href="{{ route('frontend.pages.blogSingle', $post->slug) }}"
                           class="btn btn-main blog-modern-read-more">
                            Read Article &rarr;
                        </a>

                    </div>
                </article>
            @empty
                <div class="has-text-centered">
                    <p>No blog posts found.</p>
                </div>
            @endforelse
        </div>

        @if(method_exists($posts, 'links'))
            <div class="columns mt-5 is-justify-content-center">
                <div class="column is-8-widescreen has-text-centered">
                    {{ $posts->links() }}
                </div>
            </div>
        @endif
    </div>
</section>
@endsection
