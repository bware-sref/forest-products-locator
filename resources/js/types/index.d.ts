/**
 * For shadcn-components-extend InputSelect
 */
import { 
    Dispatch,
    ReactNode,
    SetStateAction,
} from "react";
import { InertiaLinkProps } from '@inertiajs/react';
import { LucideIcon } from 'lucide-react';
import type { Map as LeafletMap } from 'leaflet';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

/**
 * Is this necessary?
 * Dunno.
 */
export interface ErrorValueType {
    errors: string[];
    [key: string]: unknown;
}

export interface SeoDefaults {
    description: string;
    ogType: string;
    twitterHandle: string | null;
    /** Origin only, no trailing slash (e.g. "https://example.com"). */
    siteUrl: string;
}

/**
 * Per-page override, shaped to match <Seo>'s props directly (see
 * resources/js/components/seo.tsx). Distinct from SeoDefaults (the
 * site-wide fallback shared on every request as `seo`) -- this is set
 * per-page as `pageSeo`, via App\Models\PageSeo::resolve() or computed
 * directly from a record's own fields for dynamic pages.
 */
export interface PageSeoOverride {
    title: string;
    description: string;
    image?: string | null;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    sidebarOpen: boolean;
    flash: FlashDataType;
    seo: SeoDefaults;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface Mill {
    id: number;
    match_id: string;
    mill_id?: string;
    // It's mill_name on the model, so I'm intentionally making a redundant field
    mill_name?: string;
    // null until the mill is geocoded
    latitude?: number | null;
    longitude?: number | null;
    year?: string;
    physical_address?: string;
    physical_city?: string;
    county_name?: string;
    physical_state?: string;
    state_id?: State|number;
    physical_zip?: string;
    // need to add mailing_address_same_as_physical boolean
    // but I need to add it to the model first
    mailing_address?: string;
    mailing_city?: string;
    // mailing_state may become a State|string
    mailing_state?: State|string;
    // need to add mailing_state_id after adding the relation to the Model
    mailing_state_id?: State|number;
    // need to add mailing_county_id after adding the relation to the Model
    mailing_county?: County|string|number;
    mailing_county_id?: County|number;
    mailing_zip?: string;
    contact_name?: string;
    contact_title?: string;
    telephone?: string;
    telephone_2?: string;
    fax?: string;
    type?: string;
    species?: string;
    email?: string;
    email_2?: string;
    web_site?: string;
    size?: string;
    modification_date?: string;
    // accessor!
    physical_address_two?: string;
    // relationships are represented as...other types!
    state?: State|string;
    county?: County|string;
    mill_types?: MillType[];
    wood_species?: WoodSpecies[];
    submitter_email?: string;
    // accessor for quickly informing the add/edit form that physical and mailing addresses are the same
    mailing_address_same_as_physical?: bool;
    [key: string]: unknown; // This allows for additional properties...
}

export interface MillType {
    id: number;
    name: string;
    mills?: Mill[];
    value: string;
    label: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface WoodSpecies {
    id: number;
    name: string;
    mills?: Mill[];
    value: string;
    label: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface State {
    id: number;
    name: string;
    slug: string;
    abbreviation: string;
    // null until the mill is geocoded
    latitude?: number | null;
    longitude?: number | null;
    polygon?: string;
    resource_summary?: string;
    counties?: County[];
    mills?: Mill[];
    state_resources?: StateResource[];
    /**
     * State page content. All of these hang directly off state_id
     * (siblings of state_page), not nested under it -- see App\Models\State.
     */
    state_page?: StatePage;
    state_contacts?: StateContact[];
    state_forest_overview?: StateForestOverview;
    state_forest_types?: StateForestType[];
    state_forest_products?: StateForestProduct[];
    state_economic_impact?: StateEconomicImpact;
    state_forestry_agency?: StateForestryAgency;
    state_assistance_categories?: StateAssistanceCategory[];
    value: string;
    label: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface StatePage {
    id: number;
    state_id: number;
    hero_headline?: string;
    hero_img_dt?: string;
    hero_img_mobile?: string;
    hero_copy?: string;
    contacts_headline?: string;
    contacts_copy?: string;
    [key: string]: unknown;
}

export interface StateContact {
    id: number;
    state_id: number;
    name?: string;
    title?: string;
    address?: string;
    phone?: string;
    phone_label?: string;
    phone_2?: string;
    phone_2_label?: string;
    email?: string;
    sort_weight: number;
    [key: string]: unknown;
}

export interface StateForestOverview {
    id: number;
    state_id: number;
    headline?: string;
    body?: string;
    image?: string;
    stat_1_label?: string;
    stat_1_value?: string;
    stat_2_label?: string;
    stat_2_value?: string;
    stat_3_label?: string;
    stat_3_value?: string;
    stat_4_label?: string;
    stat_4_value?: string;
    [key: string]: unknown;
}

export interface StateForestType {
    id: number;
    state_id: number;
    title: string;
    description?: string;
    icon?: string;
    sort_weight: number;
    [key: string]: unknown;
}

export interface StateForestProduct {
    id: number;
    state_id: number;
    label: string;
    sort_weight: number;
    [key: string]: unknown;
}

export interface StateEconomicImpact {
    id: number;
    state_id: number;
    headline?: string;
    stat_1_label?: string;
    stat_1_value?: string;
    stat_2_label?: string;
    stat_2_value?: string;
    stat_3_label?: string;
    stat_3_value?: string;
    [key: string]: unknown;
}

export interface StateForestryAgency {
    id: number;
    state_id: number;
    headline?: string;
    body?: string;
    cta_1_label?: string;
    cta_1_url?: string;
    cta_2_label?: string;
    cta_2_url?: string;
    assistance_headline?: string;
    assistance_copy?: string;
    assistance_categories?: StateAssistanceCategory[];
    [key: string]: unknown;
}

export interface StateAssistanceCategory {
    id: number;
    state_id: number;
    title: string;
    description?: string;
    sort_weight: number;
    links?: StateAssistanceLink[];
    [key: string]: unknown;
}

export interface StateAssistanceLink {
    id: number;
    state_assistance_category_id: number;
    label: string;
    description?: string;
    url: string;
    sort_weight: number;
    [key: string]: unknown;
}

export interface County {
    id: number;
    name: string;
    type?: string;
    // null until the mill is geocoded
    latitude?: number | null;
    longitude?: number | null;
    geo_shape?: string;
    county_code?: string; // string to allow for leading zeros
    fips_code?: string; // string to allow for leading zeros
    gnis_code?: string; // string to allow for leading zeros
    state?: State;
    value?: string;
    label?: string;
    [key: string]: unknown; // This allows for additional properties...
}

export type SetState<T> = Dispatch<SetStateAction<T>>;

export type SelectOption = {
  value: string;
  label: string;
  icon?: React.ComponentType<{ className?: string }>;
  [key: string]: unknown; // allow for additional properties
};

export type SearchParams = {
    q?: string;
    state?: string;
    county?: string;
    millType?: string;
    woodSpecies?: string;
    _token?: string;
    /**
     * Proximity filter fields.
     * lat, lng, and radius are always sent together or not at all —
     * the API ignores lat/lng unless radius is also present.
     */
    lat?: string;
    lng?: string;
    /** Radius in miles */
    radius?: string;
};

/**
 * Tracks the state of the browser Geolocation API permission/request.
 *
 * - idle        — user has not yet interacted with the location button
 * - requesting  — getCurrentPosition() call is in flight
 * - granted     — coordinates are available; proximity controls are active
 * - denied      — user declined the permission prompt, or the site's
 *                 location setting is blocked
 * - unavailable — the position couldn't be determined (e.g. location turned
 *                 off for the device or the browser)
 * - timeout     — no answer in time: the permission prompt was left open, or
 *                 the position took too long
 * - unsupported — the browser has no Geolocation API. The only failure a
 *                 retry can't fix; the others leave "Use my location" usable.
 */
export type GeolocationStatus = 'idle' | 'requesting' | 'granted' | 'denied' | 'unavailable' | 'timeout' | 'unsupported';

/**
 * A single result from GeocodingController::geocode, as shaped by
 * GeocodingService::geocode(). `label` is the full, normalized address
 * suitable for display.
 */
export interface GeocodeResult {
    label: string | null;
    longitude: number | null;
    latitude: number | null;
    country?: string | null;
    country_code?: string | null;
    state?: string | null;
    state_code?: string | null;
    county?: string | null;
    city?: string | null;
    zip?: string | null;
    street?: string | null;
    street_number?: string | null;
    street_address?: string | null;
}

export interface IMapConfigs {
    center: {
        latitude: number;
        longitude: number;
    };
    cluster: {
        polygon: {
            hover: boolean;
        }
    };
    tile: {
        attribution: {
            url: string;
            text: string;
            full: string;
        }
        url: string;
    };
    zoom: {
        multiple: number;
        single: number;
    };
}

/**
 * for mill map and mill list
 * It's the same as MillListProps, so it should probably just be one type for both.
 */
export interface MillListProps {
    mills: Mill[];
    children?: ReactNode;
    coordinates?: {lat: number, lng: number} | null;
    radius?: string | null;
    /** Called with the underlying Leaflet map instance once it's mounted. */
    onMapReady?: (map: LeafletMap) => void;
    mapConfigs?: IMapConfigs;
    [key: string]: unknown;
}

export interface IMillListItemProps {
    mill: Mill;
    children?: ReactNode;
    mapConfigs?: IMapConfigs;
    [key: string]: unknown;
}

export interface IMillListSkeletonProps {
    children?: ReactNode;
    [key: string]: unknown;
}

export interface IFaq {
    id: number;
    question: string;
    answer: string;
    order: number;
    faq_category_id: number | null;
    [key: string]: unknown;
}

export interface IFaqCategory {
    id: number;
    name: string;
    slug: string;
    order: number;
    faqs: IFaq[];
    [key: string]: unknown;
}

export interface StateResource {
    id: number;
    state_id: number;
    title: string;
    content: string;
    teaser?: string;
    sort_weight: number;
    [key: string]: unknown;
}

export interface MillEdit {
    id: number;
    mill_id: number;
    submitter_email: string;
    submitter_ip: string;
    approve_hash?: string;
    reject_hash?: string;
    url: string;
    proposed_changes: string;
    status: string;
    [key: string]: unknown;
}

// Spatie Honeypot
export interface IHoneypot {
    enabled: boolean;
    encryptedValidFrom: string;
    nameFieldName: string;
    unrandomizedNameFieldName: string;
    validFromFieldName: string;
    withCsp: boolean;
    [key: string]: string;
}

// Replacement for react-leaflet-markercluster's MarkerClusterGroupProps because that package is going away.
// literally lifted from its index.d.ts
export interface MarkerClusterGroupProps {
    /**
     * showCoverageOnHover
     *
     * When you mouse over a cluster it shows the bounds of its markers.
     */
    showCoverageOnHover?: boolean | undefined;

    /**
     * zoomToBoundsOnClick
     *
     * When you click a cluster we zoom to its bounds.
     */
    zoomToBoundsOnClick?: boolean | undefined;

    /**
     * spiderfyOnMaxZoom
     *
     * When you click a cluster at the bottom zoom level we spiderfy it so you can see all of its
     * markers.
     *
     * Note: the spiderfy occurs at the current zoom level if all items within the cluster are
     * still clustered at the maximum zoom level or at zoom specified by disableClusteringAtZoom
     * option.
     */
    spiderfyOnMaxZoom?: boolean | undefined;

    /**
     * removeOutsideVisibleBounds
     *
     * Clusters and markers too far from the viewport are removed from the map for performance.
     */
    removeOutsideVisibleBounds?: boolean | undefined;

    /**
     * animate
     *
     * Smoothly split / merge cluster children when zooming and spiderfying.
     * If L.DomUtil.TRANSITION is false, this option has no effect (no animation is possible).
     */
    animate?: boolean | undefined;

    /**
     * animateAddingMarkers
     *
     * If set to true (and animate option is also true) then adding individual markers
     * to the MarkerClusterGroup after it has been added to the map will add the marker
     * and animate it into the cluster.
     * Defaults to false as this gives better performance when bulk adding markers.
     * addLayers does not support this, only addLayer with individual Markers.
     */
    animateAddingMarkers?: boolean | undefined;

    /**
     * disableClusteringAtZoom
     *
     * If set, at this zoom level and below, markers will not be clustered.
     * This defaults to disabled.
     *
     * Note: you may be interested in disabling spiderfyOnMaxZoom option when using
     * disableClusteringAtZoom.
     */
    disableClusteringAtZoom?: number | undefined;

    /**
     * maxClusterRadius
     *
     * The maximum radius that a cluster will cover from the central marker (in pixels).
     * Default 80.
     * Decreasing will make more, smaller clusters.
     * You can also use a function that accepts the current map zoom
     * and returns the maximum cluster radius in pixels.
     */
    maxClusterRadius?: number | ((zoom: number) => number) | undefined;

    /**
     * polygonOptions
     *
     * Options to pass when creating the L.Polygon(points, options) to show the bounds of a cluster.
     * Defaults to empty, which lets Leaflet use the default Path options.
     */
    polygonOptions?: PolylineOptions | undefined;

    /**
     * singleMarkerMode
     *
     * If set to true, overrides the icon for all added markers to make them appear as a 1 size cluster.
     * Note: the markers are not replaced by cluster objects, only their icon is replaced.
     * Hence they still react to normal events, and option disableClusteringAtZoom does not restore
     * their previous icon (see #391).
     */
    singleMarkerMode?: boolean | undefined;

    /**
     * spiderLegPolylineOptions
     *
     * Allows you to specify PolylineOptions to style spider legs.
     * By default, they are { weight: 1.5, color: '#222', opacity: 0.5 }.
     */
    spiderLegPolylineOptions?: PolylineOptions | undefined;

    /**
     * spiderfyDistanceMultiplier
     *
     * Increase from 1 to increase the distance away from the center
     * that spiderfied markers are placed.
     * Use if you are using big marker icons (Default: 1).
     */
    spiderfyDistanceMultiplier?: number | undefined;

    /**
     * iconCreateFunction
     *
     * Function used to create the cluster icon.
     */
    iconCreateFunction?:
      | ((cluster: MarkerCluster) => Icon | DivIcon)
      | undefined;

    /**
     * spiderfyShapePositions
     *
     * Function used to override spiderfy default shape positions.
     */
    spiderfyShapePositions?:
      | ((count: number, centerPt: Point) => Point[])
      | undefined;

    /**
     * clusterPane
     *
     * Map pane where the cluster icons will be added.
     * Defaults to L.Marker's default (currently 'markerPane').
     */
    clusterPane?: string | undefined;

    /**
     * chunkedLoading
     *
     * Boolean to split the addLayers processing in to small intervals
     * so that the page does not freeze.
     */
    chunkedLoading?: boolean | undefined;

    /**
     * chunkInterval
     *
     * Time interval (in ms) during which addLayers works before pausing
     * to let the rest of the page process.
     * In particular, this prevents the page from freezing while adding a lot of markers.
     * Defaults to 200ms.
     */
    chunkInterval?: number | undefined;

    /**
     * chunkDelay
     *
     * Time delay (in ms) between consecutive periods of processing for addLayers.
     * Default to 50ms.
     */
    chunkDelay?: number | undefined;

    /**
     * chunkProgress
     *
     * Callback function that is called at the end of each chunkInterval.
     * Typically used to implement a progress indicator.
     * Defaults to null.
     */
    chunkProgress?:
      | ((processed: number, total: number, elapsed: number) => void)
      | null;

    /**
     * children
     *
     * Allow to add childrens (Marker) to the MarkerClusterGroup.
     */

    children?: React.ReactNode | null;
  }