@if(auth()->check() && auth()->user()->isType(\App\Domains\Auth\Models\User::TYPE_USER))
    @php
        $searchPages = [
            [
                'title' => 'Dashboard',
                'category' => 'Navigation',
                'keywords' => 'home overview summary dashboard',
                'url' => route('frontend.user.dashboard'),
            ],
            [
                'title' => 'Emission Trends',
                'category' => 'Research Data',
                'keywords' => 'methane emissions ch4 co2 carbon dioxide greenhouse gas trends explore data',
                'url' => route('frontend.user.data.emission-trends'),
            ],
            [
                'title' => 'Carbon Mapper - Utah Super-Emitters',
                'category' => 'Research Data',
                'keywords' => 'carbon mapper methane ch4 co2 carbon dioxide plume satellite super emitters observations detections map uinta uintah basin',
                'url' => route('frontend.user.carbon-mapper.utah'),
            ],
            [
                'title' => 'Produced Water',
                'category' => 'Research Data',
                'keywords' => 'water flux chemistry relationships evaporation ponds',
                'url' => route('frontend.user.data.produced-water'),
            ],
            [
                'title' => 'Subsurface Natural Gas Leaks',
                'category' => 'Research Data',
                'keywords' => 'natural gas leaks methane ch4 soil subsurface emissions survey',
                'url' => route('frontend.user.data.subsurface-natural-gas-leaks'),
            ],
            [
                'title' => 'Oil Well Pad Emissions',
                'category' => 'Research Data',
                'keywords' => 'oil wells well pads duchesne county methane emissions samples composition',
                'url' => route('frontend.user.data.oil-well-pad-emissions'),
            ],
            [
                'title' => 'Realtime Uinta Basin Ozone',
                'category' => 'Real-Time Data',
                'keywords' => 'ozone o3 air quality weather atmospheric conditions monitoring stations uinta uintah basin',
                'url' => route('frontend.user.data.realtime.ozone'),
            ],
            [
                'title' => 'NASA Pandora Project',
                'category' => 'Real-Time Data',
                'keywords' => 'nasa pandora atmosphere atmospheric monitoring air quality',
                'url' => route('frontend.user.data.realtime.pandora'),
            ],
            [
                'title' => 'Account Info',
                'category' => 'Navigation',
                'keywords' => 'account profile settings password user',
                'url' => route('frontend.user.account'),
            ],
        ];

        foreach (config('services.campbell_sites', []) as $key => $site) {
            $name = $site['name'] ?? \Illuminate\Support\Str::headline($key);

            $searchPages[] = [
                'title' => $name,
                'category' => 'Campbell Loggers',
                'keywords' => $name.' '.$key.' campbell logger monitoring station weather ozone methane atmospheric conditions',
                'url' => route('frontend.user.data.realtime.logger', ['site' => $key]),
            ];
        }

        foreach (config('services.other_monitoring_sites', []) as $key => $site) {
            $name = $site['name'] ?? \Illuminate\Support\Str::headline($key);

            $searchPages[] = [
                'title' => $name,
                'category' => 'Other Monitoring Sites',
                'keywords' => $name.' '.$key.' monitoring station realtime real-time data',
                'url' => route('frontend.user.data.realtime.other', ['site' => $key]),
            ];
        }
    @endphp

    <div class="dashboard-search" id="dashboardSearch">
        <div class="dashboard-search-input-wrapper">
            <i class="c-icon cil-magnifying-glass dashboard-search-icon"
               aria-hidden="true"></i>

            <input
                type="search"
                id="dashboardSearchInput"
                class="dashboard-search-input"
                placeholder="Search website..."
                aria-label="Search website"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="dashboardSearchResults"
                aria-expanded="false"
                autocomplete="off"
                spellcheck="false"
            >
        </div>

        <div
            id="dashboardSearchResults"
            class="dashboard-search-results"
            role="listbox"
            aria-label="Website search results"
            hidden
        ></div>

        <div
            id="dashboardSearchStatus"
            class="sr-only"
            role="status"
            aria-live="polite"
        ></div>

        <script type="application/json" id="dashboardSearchData">
            @json($searchPages)
        </script>
    </div>
@endif
