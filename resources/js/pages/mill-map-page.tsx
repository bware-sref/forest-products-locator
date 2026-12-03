import {
    // MouseEvent,
    // useCallback,
    lazy,
    Suspense,
    useEffect,
    useMemo,
    useState,
} from "react";
import AppLayout from '@/layouts/app-layout';
import { ClientOnly } from '@/components/client-only';
import {
    type MillType,
    type PageSeoOverride,
    type State,
    type WoodSpecies,
} from '@/types';
import {
    usePage,
} from '@inertiajs/react';
import { Seo } from '@/components/seo';
import { useMills } from '@/hooks/use-mills';
import MillFilters from '@/components/mill-filters';
import { MillFiltersPanel } from '@/components/mill-filters-panel';
import { useFilterPanel } from '@/hooks/use-filter-panel';
import MillResultsEmpty from '@/components/mill-results-empty';

// MillMap (and everything it pulls in transitively — react-leaflet, leaflet
// itself) touches window/document at import time, which crashes SSR. Lazy
// loading it means the module is only ever fetched in the browser, since
// ClientOnly keeps it from being rendered (and thus imported) server-side.
const MillMap = lazy(() => import('@/components/mill-map'));
// import {
//     Button
// } from "@/components/ui/button";
// import {
//     DialogDrawer
// } from "@/components/extend/dialog-drawer";
// import {
//     DialogProps
// } from "vaul";
// import {
//     DownloadIcon,
//     SlidersHorizontalIcon
// } from "lucide-react";
// import { Spinner } from '@/components/ui/spinner';
import {
    TitleFilterBar
} from "@/components/title-filter-bar";

// type-only: erased at compile time, so this doesn't pull leaflet into SSR
import type { Map } from "leaflet";

export default function MillMapPage() {
    const page = usePage<{
        states: State[];
        millTypes?: MillType[];
        woodSpecies?: WoodSpecies[];
        pageTitle?: string;
        pageSeo: PageSeoOverride;
        millsApiUrl: string;
        csrf_token: string;
        mapConfigs: undefined;
    }>();

    /**
     * useMills hook
     */
    const {
        mills,
        states,
        counties,
        searchText,
        searchParams,
        filterResetKey,
        isLoading,
        loadError,
        handleRetryLoadClick,
        isDownloading,
        exportError,
        handleTextSearchChange,
        handleStateSelectChange,
        handleCountySelectChange,
        handleMillTypeSelectChange,
        handleWoodSpeciesSelectChange,
        handleClearFiltersClick,
        handleExportClick,
        geolocationStatus,
        handleRequestLocationClick,
        handleRadiusSelectChange,
        coordinates,
        radius,
        handleCustomLocationSubmit,
        isGeocoding,
        geocodeError,
        locationLabel,
        handleResetLocationClick,
        isLocationActive,
        activeFilters,
        handleRemoveFilter,
        millTypeOptions,
        woodSpeciesOptions,
    } = useMills({
        millsApiUrl: page.props.millsApiUrl,
        rawStates: page.props.states,
        millTypes: page.props.millTypes,
        woodSpecies: page.props.woodSpecies,
        csrfToken: page.props.csrf_token,
    });

    const filterPanel = useFilterPanel();

    /**
     * catch the map so we can use external controls!
     * need to use map or else it makes no sense to save its state
     * it might not make sense to save map's state
     * let's see what happens if we remove it...
     */
    const [map, setMap] = useState<Map | null>(null);
    const mapConfigs = page.props.mapConfigs;


    /**
     * We need to add position and radius to the return values from useMills and use them to display the following:
     * - successful location request should add a map pin at the users location
     * - selecting a radius should add a circle around the user's location
     * - yeah, we don't seem to need to save user's location
     */
    const displayMap = useMemo(() => (
        <ClientOnly fallback={<div className="lg:min-h-screen w-full" />}>
            <Suspense fallback={<div className="lg:min-h-screen w-full" />}>
                <MillMap
                    mills={mills}
                    className="lg:min-h-screen"
                    radius={radius}
                    coordinates={coordinates}
                    onMapReady={setMap}
                    // a blank map looks the same as "still loading", so say when nothing matched
                    notice={!isLoading && mills.length === 0 ? (
                        <MillResultsEmpty
                            className="rounded-md border border-beluga bg-lorne p-6 shadow-md"
                            loadError={loadError}
                            onClearFiltersClick={handleClearFiltersClick}
                            onRetryClick={handleRetryLoadClick}
                        />
                    ) : null}
                    mapConfigs={mapConfigs}
                />
            </Suspense>
        </ClientOnly>
    ), [mills, radius, coordinates, isLoading, loadError, handleClearFiltersClick, handleRetryLoadClick, mapConfigs]);

    // handle map focus when coordinates are found
    useEffect(() => {
        if (map && coordinates) {
            // console.log(`flying to ${coordinates?.lat} and ${coordinates?.lng}`);
            map?.flyTo([coordinates?.lat, coordinates?.lng], 10);
        }
        // console.log('map: ', map);
    }, [coordinates, map]);

    return (


        <AppLayout>
            <Seo {...page.props.pageSeo} />

            <TitleFilterBar
                // onClickCapture={}
                headline={page.props.pageTitle || ''}
                isDownloading={isDownloading}
                exportError={exportError}
                isLoading={isLoading}
                loadError={loadError}
                handleExportClick={handleExportClick}
                millCount={mills.length}
                filtersOpen={filterPanel.open}
                onFiltersToggle={filterPanel.toggle}
                isDesktop={filterPanel.isDesktop}
                activeFilters={activeFilters}
                onRemoveFilter={handleRemoveFilter}
            />

            {/**
             * full screen-width wrapper
             * height should be screen-height minus the header height, h-20 (~5rem) 
            */}
            <div
                data-thing="map-page-wrap" 
                className="relative flex flex-col w-full h-full items-center text-velvet lg:justify-center">
                {/**
                 * Desktop: floats over the full-width map, outside the map element so scrolling and dragging in the
                 * panel don't pan or zoom the map. Its left edge overhangs the content column by 30px, per the
                 * approved design. The content column's left edge is the title bar's: 2rem, or centered at 80rem.
                 * z-60 clears the map (z-50).
                 */}
                <MillFiltersPanel
                    open={filterPanel.open}
                    onOpenChange={filterPanel.setOpen}
                    isDesktop={filterPanel.isDesktop}
                    className="absolute z-60 top-5 left-[calc(max(2rem,(100vw-80rem)/2)-30px)] w-md rounded-sm"
                >
                    <MillFilters
                        headline={page.props.pageTitle || ''}
                        textSearch={searchText}
                        states={states}
                        counties={counties}
                        millTypes={millTypeOptions}
                        woodSpecies={woodSpeciesOptions}
                        filterResetKey={filterResetKey}
                        isLoading={isLoading}
                        loadError={loadError}
                        isDownloading={isDownloading}
                        onTextSearchChange={handleTextSearchChange}
                        onStateSelectChange={handleStateSelectChange}
                        onCountySelectChange={handleCountySelectChange}
                        onMillTypesSelectChange={handleMillTypeSelectChange}
                        onWoodSpeciesSelectChange={handleWoodSpeciesSelectChange}
                        onClearFiltersClick={handleClearFiltersClick}
                        // onExportClick={handleExportClick}
                        searchParams={searchParams}
                        geolocationStatus={geolocationStatus}
                        onRequestLocationClick={handleRequestLocationClick}
                        onRadiusSelectChange={handleRadiusSelectChange}
                        isLocationActive={isLocationActive}
                        onCustomLocationSubmit={handleCustomLocationSubmit}
                        onResetLocationClick={handleResetLocationClick}
                        isGeocoding={isGeocoding}
                        geocodeError={geocodeError}
                        locationLabel={locationLabel}
                        millCount={mills.length}
                        onShowResultsClick={filterPanel.isDesktop ? undefined : () => filterPanel.setOpen(false)}
                        announceStatus={!filterPanel.isDesktop}
                    screenReaderHeading={filterPanel.isDesktop ? 'Filters' : undefined}
                    />
                </MillFiltersPanel>

                {/* content column: max-width 1280px */}
                <div
                    data-thing="map-wrap" 
                    className="flex flex-col w-full items-start justify-center opacity-100 transition-opacity duration-750 lg:grow starting:opacity-0">
                    {displayMap}
                </div>
            </div>
        </AppLayout>
    );
}
