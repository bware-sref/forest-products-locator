import { cn } from "@/lib/utils"
import { Button } from "@/components/ui/button"
import { ButtonGroup } from "@/components/ui/button-group"
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import {
    PlaceAutocomplete,
    type PlaceAutocompleteProps,
} from "@/components/ui/place-autocomplete"
import type { CheckboxItem } from "@radix-ui/react-dropdown-menu"
import type {
    Circle,
    CircleMarker,
    DivIconOptions,
    Draw,
    DrawEvents,
    DrawMap,
    DrawOptions,
    EditToolbar,
    ErrorEvent,
    FeatureGroup,
    LatLngExpression,
    LayerGroup,
    Map as LeafletMap,
    LocateOptions,
    LocationEvent,
    Marker,
    // declared by @types/leaflet.markercluster (loaded via "types" in tsconfig.json)
    MarkerCluster,
    PointExpression,
    Polygon,
    Polyline,
    Popup,
    PopupEvent,
    Rectangle,
    TileLayer,
    Tooltip,
} from "leaflet"
// import MarkerClusterGroup from "react-leaflet-markercluster"
// import MarkerClusterGroup from "react-leaflet-cluster"
import "leaflet-draw/dist/leaflet.draw.css"
import "leaflet/dist/leaflet.css"
// for react-leaflet-cluster (as opposed react-leaflet-markercluster)
import "react-leaflet-cluster/dist/assets/MarkerCluster.css"
import "react-leaflet-cluster/dist/assets/MarkerCluster.Default.css"
import {
    CircleIcon,
    LayersIcon,
    LoaderCircleIcon,
    MapPinIcon,
    MinusIcon,
    NavigationIcon,
    PenLineIcon,
    PentagonIcon,
    PlusIcon,
    SquareIcon,
    Trash2Icon,
    Undo2Icon,
    WaypointsIcon,
} from "lucide-react"
import { useTheme } from "next-themes"
// 
// we have to change some things to use this without NextJS
//import dynamic from "next/dynamic"
// Replace dynamic imports with namespace import?
import * as ReactLeaflet from "react-leaflet"
import {
    createContext,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
// prevent eslint error
// ComponentType is needed when this component is used with NextJS but not with React
//    type ComponentType,
    type ReactNode,
    type Ref,
} from "react"
import { renderToString } from "react-dom/server"
import {
    useMap,
    useMapEvents,
    type CircleMarkerProps,
    type CircleProps,
    type LayerGroupProps,
    type MapContainerProps,
    type MarkerProps,
    type PolygonProps,
    type PolylineProps,
    type PopupProps,
    type RectangleProps,
    type TileLayerProps,
    type TooltipProps,
    // have to import WMSTileLayer and ...Props from React Leaflet to 
    type WMSTileLayerProps,
} from "react-leaflet"
// import type { MarkerClusterGroupProps } from "react-leaflet-markercluster"
import type { MarkerClusterGroupProps } from "@/types";
// so weird; the line below is flagged as an error, but without it, the markerclusters don't get styled.
// import "react-leaflet-markercluster/styles"
import {
    useLeaflet,
} from "@/hooks/use-leaflet";

// BEGIN dynamic imports
/*
const LeafletMapContainer = dynamic(
    async () => (await import("react-leaflet")).MapContainer,
    { ssr: false }
)
const LeafletTileLayer = dynamic(
    async () => (await import("react-leaflet")).TileLayer,
    { ssr: false }
)
const LeafletMarker = dynamic(
    async () => (await import("react-leaflet")).Marker,
    { ssr: false }
)
const LeafletPopup = dynamic(
    async () => (await import("react-leaflet")).Popup,
    { ssr: false }
)
const LeafletTooltip = dynamic(
    async () => (await import("react-leaflet")).Tooltip,
    { ssr: false }
)
const LeafletCircle = dynamic(
    async () => (await import("react-leaflet")).Circle,
    { ssr: false }
)
const LeafletCircleMarker = dynamic(
    async () => (await import("react-leaflet")).CircleMarker,
    { ssr: false }
)
const LeafletPolyline = dynamic(
    async () => (await import("react-leaflet")).Polyline,
    { ssr: false }
)
const LeafletPolygon = dynamic(
    async () => (await import("react-leaflet")).Polygon,
    { ssr: false }
)
const LeafletRectangle = dynamic(
    async () => (await import("react-leaflet")).Rectangle,
    { ssr: false }
)
const LeafletLayerGroup = dynamic(
    async () => (await import("react-leaflet")).LayerGroup,
    { ssr: false }
)
const LeafletFeatureGroup = dynamic(
    async () => (await import("react-leaflet")).FeatureGroup,
    { ssr: false }
)
const LeafletMarkerClusterGroup = dynamic(
    async () => await import("react-leaflet-markercluster"),
    { ssr: false }
) as ComponentType<MarkerClusterGroupProps>
*/
// END dynamic imports

// the following replace dynamic imports
const LeafletMapContainer = ReactLeaflet.MapContainer
const LeafletTileLayer = ReactLeaflet.TileLayer
const LeafletMarker = ReactLeaflet.Marker
const LeafletPopup = ReactLeaflet.Popup
const LeafletTooltip = ReactLeaflet.Tooltip
const LeafletCircle = ReactLeaflet.Circle
const LeafletCircleMarker = ReactLeaflet.CircleMarker
const LeafletPolyline = ReactLeaflet.Polyline
const LeafletPolygon = ReactLeaflet.Polygon
const LeafletRectangle = ReactLeaflet.Rectangle
const LeafletLayerGroup = ReactLeaflet.LayerGroup
const LeafletFeatureGroup = ReactLeaflet.FeatureGroup
const LeafletWMSTileLayer = ReactLeaflet.WMSTileLayer

// don't forget LeafletMarkerClusterGroup
import LeafletMarkerClusterGroup from "react-leaflet-markercluster"

function Map({
    zoom = 15,
    maxZoom = 18,
    className,
    // added attributionControl because it was hardcoded to be false
    // default must be explicit: Leaflet's setOptions copies undefined values too, so passing
    // attributionControl={undefined} overrides Leaflet's own default of true and no control is created
    attributionControl = true,
    // it also bothers me that zoomControl is hardcoded to be false but I don't want to fool with that now.
    zoomControl = false,
    ...props
// }: Omit<MapContainerProps, "zoomControl"> & {
}: MapContainerProps & {
    center: LatLngExpression
    ref?: Ref<LeafletMap>
}) {
    return (
        <LeafletMapContainer
            zoom={zoom}
            maxZoom={maxZoom}
            attributionControl={attributionControl}
            zoomControl={zoomControl}
            className={cn(
                "z-50 size-full min-h-96 flex-1",
                className
            )}
            {...props}
        />
    )
}

interface MapTileLayerOption {
    name: string
    url: string
    attribution?: string
}

interface MapLayerGroupOption
    extends Pick<React.ComponentProps<typeof CheckboxItem>, "disabled"> {
    name: string
}

interface MapLayersContextType {
    registerTileLayer: (layer: MapTileLayerOption) => void
    tileLayers: MapTileLayerOption[]
    selectedTileLayer: string
    setSelectedTileLayer: (name: string) => void
    registerLayerGroup: (layer: MapLayerGroupOption) => void
    layerGroups: MapLayerGroupOption[]
    activeLayerGroups: string[]
    setActiveLayerGroups: (names: string[]) => void
}

const MapLayersContext = createContext<MapLayersContextType | null>(null)

function useMapLayersContext() {
    return useContext(MapLayersContext)
}

function MapTileLayer({
    name = "Default",
    url,
    attribution,
    darkUrl,
    darkAttribution,
    ...props
}: Partial<TileLayerProps> & {
    name?: string
    darkUrl?: string
    darkAttribution?: string
    ref?: Ref<TileLayer>
}) {
    const map = useMap()
    if (map.attributionControl) {
        map.attributionControl.setPrefix("")
    }

    const context = useContext(MapLayersContext)
    const DEFAULT_URL =
        "https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}.png"
    const DEFAULT_DARK_URL =
        "https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}.png"

    const { resolvedTheme } = useTheme()
    const resolvedUrl =
        resolvedTheme === "dark"
            ? (darkUrl ?? url ?? DEFAULT_DARK_URL)
            : (url ?? DEFAULT_URL)
    const resolvedAttribution =
        resolvedTheme === "dark" && darkAttribution
            ? darkAttribution
            : (attribution ??
              '&copy; <a href="http://www.openstreetmap.org/copyright">OpenStreetMap</a>, &copy; <a href="https://carto.com/attributions">CARTO</a>')

    useEffect(() => {
        if (context) {
            context.registerTileLayer({
                name,
                url: resolvedUrl,
                attribution: resolvedAttribution,
            })
        }
        // prevent bug with eslint react-hooks
        // alleged missing dependencies are resolvedUrl and resolvedAttribution
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [context, name, url, attribution])

    if (context && context.selectedTileLayer !== name) {
        return null
    }

    return (
        <LeafletTileLayer
            url={resolvedUrl}
            attribution={resolvedAttribution}
            {...props}
        />
    )
}

function MapLayerGroup({
    name,
    disabled,
    ...props
}: LayerGroupProps & MapLayerGroupOption & { ref?: Ref<LayerGroup> }) {
    const context = useMapLayersContext()

    useEffect(() => {
        if (context) {
            context.registerLayerGroup({
                name,
                disabled,
            })
        }
    }, [context, name, disabled])

    if (context && !context.activeLayerGroups.includes(name)) {
        return null
    }

    return <LeafletLayerGroup {...props} />
}

function MapFeatureGroup({
    name,
    disabled,
    ...props
}: LayerGroupProps & MapLayerGroupOption & { ref?: Ref<FeatureGroup> }) {
    const context = useMapLayersContext()

    useEffect(() => {
        if (context) {
            context.registerLayerGroup({
                name,
                disabled,
            })
        }
    }, [context, name, disabled])

    if (context && !context.activeLayerGroups.includes(name)) {
        return null
    }

    return <LeafletFeatureGroup {...props} />
}

function MapLayers({
    defaultTileLayer,
    defaultLayerGroups = [],
    ...props
}: Omit<React.ComponentProps<typeof MapLayersContext.Provider>, "value"> & {
    defaultTileLayer?: string
    defaultLayerGroups?: string[]
}) {
    const [tileLayers, setTileLayers] = useState<MapTileLayerOption[]>([])
    const [selectedTileLayer, setSelectedTileLayer] = useState<string>(
        defaultTileLayer || ""
    )
    const [layerGroups, setLayerGroups] = useState<MapLayerGroupOption[]>([])
    const [activeLayerGroups, setActiveLayerGroups] =
        useState<string[]>(defaultLayerGroups)

    function registerTileLayer(tileLayer: MapTileLayerOption) {
        setTileLayers((prevTileLayers) => {
            if (prevTileLayers.some((layer) => layer.name === tileLayer.name)) {
                return prevTileLayers
            }
            return [...prevTileLayers, tileLayer]
        })
    }

    function registerLayerGroup(layerGroup: MapLayerGroupOption) {
        setLayerGroups((prevLayerGroups) => {
            if (
                prevLayerGroups.some((group) => group.name === layerGroup.name)
            ) {
                return prevLayerGroups
            }
            return [...prevLayerGroups, layerGroup]
        })
    }

    useEffect(() => {
        // Error: Invalid defaultValue
        if (
            defaultTileLayer &&
            tileLayers.length > 0 &&
            !tileLayers.some((tileLayer) => tileLayer.name === defaultTileLayer)
        ) {
            throw new Error(
                `Invalid defaultTileLayer "${defaultTileLayer}" provided to MapLayers. It must match a MapTileLayer's name prop.`
            )
        }

        // Set initial selected tile layer
        if (tileLayers.length > 0 && !selectedTileLayer) {
            const validDefaultValue =
                defaultTileLayer &&
                tileLayers.some((layer) => layer.name === defaultTileLayer)
                    ? defaultTileLayer
                    : tileLayers[0].name
            // prevent false positive error due to bug in eslint react-hooks
            // eslint flags out setSelectTileLayer() as a setState() invocation.
            // eslint-disable-next-line react-hooks/set-state-in-effect
            setSelectedTileLayer(validDefaultValue)
        }

        // Error: Invalid defaultActiveLayerGroups
        if (
            defaultLayerGroups.length > 0 &&
            layerGroups.length > 0 &&
            defaultLayerGroups.some(
                (name) => !layerGroups.some((group) => group.name === name)
            )
        ) {
            throw new Error(
                `Invalid defaultLayerGroups value provided to MapLayers. All names must match a MapLayerGroup's name prop.`
            )
        }
    }, [
        tileLayers,
        defaultTileLayer,
        selectedTileLayer,
        layerGroups,
        defaultLayerGroups,
    ])

    return (
        <MapLayersContext.Provider
            value={{
                registerTileLayer,
                tileLayers,
                selectedTileLayer,
                setSelectedTileLayer,
                registerLayerGroup,
                layerGroups,
                activeLayerGroups,
                setActiveLayerGroups,
            }}
            {...props}
        />
    )
}

function MapLayersControl({
    tileLayersLabel = "Map Type",
    layerGroupsLabel = "Layers",
    className,
    ...props
}: React.ComponentProps<"button"> & {
    tileLayersLabel?: string
    layerGroupsLabel?: string
}) {
    const layersContext = useMapLayersContext()
    if (!layersContext) {
        throw new Error("MapLayersControl must be used within MapLayers")
    }

    const {
        tileLayers,
        selectedTileLayer,
        setSelectedTileLayer,
        layerGroups,
        activeLayerGroups,
        setActiveLayerGroups,
    } = layersContext

    if (tileLayers.length === 0 && layerGroups.length === 0) {
        return null
    }

    function handleLayerGroupToggle(name: string, checked: boolean) {
        setActiveLayerGroups(
            checked
                ? [...activeLayerGroups, name]
                : activeLayerGroups.filter((groupName) => groupName !== name)
        )
    }

    const showTileLayersDropdown = tileLayers.length > 1
    const showLayerGroupsDropdown = layerGroups.length > 0

    if (!showTileLayersDropdown && !showLayerGroupsDropdown) {
        return null
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="secondary"
                    size="icon-sm"
                    aria-label="Select layers"
                    title="Select layers"
                    className={cn(
                        "absolute top-1 right-1 z-1000 border",
                        className
                    )}
                    {...props}>
                    <LayersIcon />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="z-1000">
                {showTileLayersDropdown && (
                    <>
                        <DropdownMenuLabel>{tileLayersLabel}</DropdownMenuLabel>
                        <DropdownMenuRadioGroup
                            value={selectedTileLayer}
                            onValueChange={setSelectedTileLayer}>
                            {tileLayers.map((tileLayer) => (
                                <DropdownMenuRadioItem
                                    key={tileLayer.name}
                                    value={tileLayer.name}>
                                    {tileLayer.name}
                                </DropdownMenuRadioItem>
                            ))}
                        </DropdownMenuRadioGroup>
                    </>
                )}
                {showTileLayersDropdown && showLayerGroupsDropdown && (
                    <DropdownMenuSeparator />
                )}
                {showLayerGroupsDropdown && (
                    <>
                        <DropdownMenuLabel>
                            {layerGroupsLabel}
                        </DropdownMenuLabel>
                        {layerGroups.map((layerGroup) => (
                            <DropdownMenuCheckboxItem
                                key={layerGroup.name}
                                checked={activeLayerGroups.includes(
                                    layerGroup.name
                                )}
                                disabled={layerGroup.disabled}
                                onCheckedChange={(checked) =>
                                    handleLayerGroupToggle(
                                        layerGroup.name,
                                        checked
                                    )
                                }>
                                {layerGroup.name}
                            </DropdownMenuCheckboxItem>
                        ))}
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    )
}

function MapMarker({
    icon = <MapPinIcon className="size-6" />,
    iconAnchor = [12, 12],
    bgPos,
    popupAnchor,
    tooltipAnchor,
    ...props
}: Omit<MarkerProps, "icon"> &
    Pick<
        DivIconOptions,
        "iconAnchor" | "bgPos" | "popupAnchor" | "tooltipAnchor"
    > & {
        icon?: ReactNode
        ref?: Ref<Marker>
    }) {
    const { L } = useLeaflet()
    const { eventHandlers } = props
    // popup keyboard support, merged with any handlers the caller passed
    const handlers = useMemo(() => ({
        ...eventHandlers,
        popupopen: (e: PopupEvent) => {
            onPopupOpen(e)
            eventHandlers?.popupopen?.(e)
        },
        popupclose: (e: PopupEvent) => {
            onPopupClose(e)
            eventHandlers?.popupclose?.(e)
        },
    }), [eventHandlers])

    if (!L) return null

    return (
        <LeafletMarker
            icon={L.divIcon({
                // the icon is decoration; the marker's accessible name comes from its `title` prop
                html: renderToString(<span className="contents" aria-hidden="true">{icon}</span>),
                iconAnchor,
                ...(bgPos ? { bgPos } : {}),
                ...(popupAnchor ? { popupAnchor } : {}),
                ...(tooltipAnchor ? { tooltipAnchor } : {}),
            })}
            riseOnHover
            {...props}
            eventHandlers={handlers}
        />
    )
}

/**
 * Keyboard support for a marker's popup, which Leaflet doesn't give us:
 * - Focus moves into the popup when it opens. Otherwise keyboard users have to Tab past every other marker
 *   to reach it, and panning along the way can push it out of view.
 * - Esc closes it while focus is anywhere in the map. Leaflet only handles Esc when the map container
 *   itself has focus, not a marker or the popup.
 * - Focus goes back to the marker when the popup closes, if focus was in the popup (or was lost).
 */
const popupCleanups = new WeakMap<Popup, () => void>()
let popupHeadingCount = 0

function onPopupOpen(e: PopupEvent) {
    const popup = e.popup
    const marker = e.target as Marker
    // Leaflet's typings leave out _map; it's set while the marker is on a map
    const map = (marker as unknown as { _map?: LeafletMap })._map
    const container = popup.getElement()
    if (!container || !map) return

    // a non-modal dialog: Tab can still leave it, Esc closes it
    container.setAttribute("role", "dialog")
    container.tabIndex = -1

    const mapContainer = map.getContainer()
    const onKeydown = (event: KeyboardEvent) => {
        if (event.key !== "Escape" || !popup.isOpen()) return
        event.preventDefault()
        popup.close()
    }
    mapContainer.addEventListener("keydown", onKeydown)
    popupCleanups.set(popup, () => mapContainer.removeEventListener("keydown", onKeydown))

    // react-leaflet renders the content after the popup opens, so wait a frame for the heading
    requestAnimationFrame(() => {
        if (!popup.isOpen()) return
        const heading = container.querySelector<HTMLElement>("h1, h2, h3, h4, h5, h6")
        if (heading) {
            heading.id ||= `map-popup-heading-${++popupHeadingCount}`
            container.setAttribute("aria-labelledby", heading.id)
        }
        // Leaflet's autoPan brings the popup into view; don't let the browser scroll the map pane as well
        container.focus({ preventScroll: true })
    })
}

function onPopupClose(e: PopupEvent) {
    const popup = e.popup
    const marker = e.target as Marker
    const container = popup.getElement()

    popupCleanups.get(popup)?.()
    popupCleanups.delete(popup)

    // without the fade animation Leaflet has already removed the popup, which drops focus to <body>
    const active = document.activeElement
    const focusWasInPopup = !active || active === document.body || (container?.contains(active) ?? false)
    // otherwise the user has moved on, e.g. to another marker, so leave focus where it is
    if (!focusWasInPopup) return

    // the marker may be gone, e.g. folded into a cluster on zoom; then fall back to the map itself
    const markerElement = marker.getElement()
    const map = (marker as unknown as { _map?: LeafletMap })._map
    const target = markerElement?.isConnected ? markerElement : map?.getContainer()
    target?.focus({ preventScroll: true })
}

function MapMarkerClusterGroup({
    polygonOptions = {
        className: "fill-foreground stroke-foreground stroke-2",
    },
    spiderLegPolylineOptions = {
        className: "fill-foreground stroke-foreground stroke-2",
    },
    icon,
    ...props
// }: Omit<MarkerClusterGroupProps, "iconCreateFunction"> & {
}: Omit<MarkerClusterGroupProps, "iconCreateFunction"> & {
    children: ReactNode
    icon?: (markerCount: number) => ReactNode
}) {
    const { L } = useLeaflet()
    if (!L) return null

    const iconCreateFunction = icon
        ? (cluster: MarkerCluster) => {
              const markerCount = cluster.getChildCount()
              const iconNode = icon(markerCount)
              return L.divIcon({
                  html: renderToString(iconNode),
              })
          }
        : undefined

    return (
        <LeafletMarkerClusterGroup
            polygonOptions={polygonOptions}
            spiderLegPolylineOptions={spiderLegPolylineOptions}
            iconCreateFunction={iconCreateFunction}
            {...props}
        />
    )
}

function MapCircle({
    className,
    ...props
}: CircleProps & { ref?: Ref<Circle> }) {
    return (
        <LeafletCircle
            className={cn(
                "fill-foreground stroke-foreground stroke-2",
                className
            )}
            {...props}
        />
    )
}

function MapCircleMarker({
    className,
    ...props
}: CircleMarkerProps & { ref?: Ref<CircleMarker> }) {
    return (
        <LeafletCircleMarker
            className={cn(
                "fill-foreground stroke-foreground stroke-2",
                className
            )}
            {...props}
        />
    )
}

function MapPolyline({
    className,
    ...props
}: PolylineProps & { ref?: Ref<Polyline> }) {
    return (
        <LeafletPolyline
            className={cn(
                "fill-foreground stroke-foreground stroke-2",
                className
            )}
            {...props}
        />
    )
}

function MapPolygon({
    className,
    ...props
}: PolygonProps & { ref?: Ref<Polygon> }) {
    return (
        <LeafletPolygon
            className={cn(
                "fill-foreground stroke-foreground stroke-2",
                className
            )}
            {...props}
        />
    )
}

function MapRectangle({
    className,
    ...props
}: RectangleProps & { ref?: Ref<Rectangle> }) {
    return (
        <LeafletRectangle
            className={cn(
                "fill-foreground stroke-foreground stroke-2",
                className
            )}
            {...props}
        />
    )
}

function MapPopup({
    className,
    ...props
}: Omit<PopupProps, "content"> & { ref?: Ref<Popup> }) {
    return (
        <LeafletPopup
            className={cn(
                "bg-popover text-popover-foreground animate-in fade-out-0 fade-in-0 zoom-out-95 zoom-in-95 slide-in-from-bottom-2 z-50 w-72 rounded-md border p-4 font-sans shadow-md outline-hidden",
                className
            )}
            {...props}
        />
    )
}

function MapTooltip({
    className,
    children,
    side = "top",
    sideOffset = 15,
    ...props
}: Omit<TooltipProps, "offset"> & {
    side?: "top" | "right" | "bottom" | "left"
    sideOffset?: number
    ref?: Ref<Tooltip>
}) {
    const ARROW_POSITION_CLASSES = {
        top: "bottom-0.5 left-1/2 -translate-x-1/2 translate-y-1/2",
        bottom: "top-0.5 left-1/2 -translate-x-1/2 -translate-y-1/2",
        left: "right-0.5 top-1/2 translate-x-1/2 -translate-y-1/2",
        right: "left-0.5 top-1/2 -translate-x-1/2 -translate-y-1/2",
    }
    const DEFAULT_OFFSET = {
        top: [0, -sideOffset] satisfies PointExpression,
        bottom: [0, sideOffset] satisfies PointExpression,
        left: [-sideOffset, 0] satisfies PointExpression,
        right: [sideOffset, 0] satisfies PointExpression,
    }

    return (
        <LeafletTooltip
            className={cn(
                "animate-in fade-in-0 zoom-in-95 fade-out-0 zoom-out-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2 relative z-50 w-fit text-xs text-balance transition-opacity",
                className
            )}
            data-side={side}
            direction={side}
            offset={DEFAULT_OFFSET[side]}
            opacity={1}
            {...props}>
            {children}
            <div
                className={cn(
                    "bg-foreground fill-foreground absolute z-50 size-2.5 rotate-45 rounded-[2px]",
                    ARROW_POSITION_CLASSES[side]
                )}
            />
        </LeafletTooltip>
    )
}

function MapZoomControl({ className, ...props }: React.ComponentProps<"div">) {
    const map = useMap()
    const [zoomLevel, setZoomLevel] = useState(map.getZoom())

    useMapEvents({
        zoomend: () => {
            setZoomLevel(map.getZoom())
        },
    })

    return (
        <MapControlContainer className={cn("top-1 left-1", className)}>
            <ButtonGroup
                orientation="vertical"
                aria-label="Zoom controls"
                {...props}>
                <Button
                    type="button"
                    size="icon-sm"
                    variant="secondary"
                    aria-label="Zoom in"
                    title="Zoom in"
                    className="border"
                    disabled={zoomLevel >= map.getMaxZoom()}
                    onClick={() => map.zoomIn()}>
                    <PlusIcon />
                </Button>
                <Button
                    type="button"
                    size="icon-sm"
                    variant="secondary"
                    aria-label="Zoom out"
                    title="Zoom out"
                    className="border"
                    disabled={zoomLevel <= map.getMinZoom()}
                    onClick={() => map.zoomOut()}>
                    <MinusIcon />
                </Button>
            </ButtonGroup>
        </MapControlContainer>
    )
}

function MapLocatePulseIcon() {
    return (
        <div className="absolute -top-1 -right-1 flex size-3 rounded-full">
            <div className="bg-primary absolute inline-flex size-full animate-ping rounded-full opacity-75" />
            <div className="bg-primary relative inline-flex size-3 rounded-full" />
        </div>
    )
}

function MapLocateControl({
    className,
    watch = false,
    onLocationFound,
    onLocationError,
    ...props
}: React.ComponentProps<"button"> &
    Pick<LocateOptions, "watch"> & {
        onLocationFound?: (location: LocationEvent) => void
        onLocationError?: (error: ErrorEvent) => void
    }) {
    const map = useMap()
    const [isLocating, setIsLocating] = useDebounceLoadingState(200)
    const [position, setPosition] = useState<LatLngExpression | null>(null)

    function startLocating() {
        setIsLocating(true)
        map.locate({ setView: true, maxZoom: map.getMaxZoom(), watch })
        map.on("locationfound", (location: LocationEvent) => {
            setPosition(location.latlng)
            setIsLocating(false)
            onLocationFound?.(location)
        })
        map.on("locationerror", (error: ErrorEvent) => {
            setPosition(null)
            setIsLocating(false)
            onLocationError?.(error)
        })
    }

    function stopLocating() {
        map.stopLocate()
        map.off("locationfound")
        map.off("locationerror")
        setPosition(null)
        setIsLocating(false)
    }

    // prevent eslint bug with react-hooks
    // allegedly stopLocating is a missing dependency...but look up
    // Xeslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => () => stopLocating())

    return (
        <MapControlContainer className={cn("right-1 bottom-1", className)}>
            <Button
                type="button"
                size="icon-sm"
                variant={position ? "default" : "secondary"}
                onClick={position ? stopLocating : startLocating}
                disabled={isLocating}
                title={
                    isLocating
                        ? "Locating..."
                        : position
                          ? "Stop tracking"
                          : "Track location"
                }
                aria-label={
                    isLocating
                        ? "Locating..."
                        : position
                          ? "Stop location tracking"
                          : "Start location tracking"
                }
                className="border"
                {...props}>
                {isLocating ? (
                    <LoaderCircleIcon className="animate-spin" />
                ) : (
                    <NavigationIcon />
                )}
            </Button>
            {position && (
                <MapMarker position={position} icon={<MapLocatePulseIcon />} />
            )}
        </MapControlContainer>
    )
}

function MapSearchControl({ className, ...props }: PlaceAutocompleteProps) {
    return (
        <MapControlContainer
            className={cn("top-1 left-1 z-1001 w-60", className)}>
            <PlaceAutocomplete {...props} />
        </MapControlContainer>
    )
}

type MapDrawShape = "marker" | "polyline" | "circle" | "rectangle" | "polygon"
type MapDrawAction = "edit" | "delete"
type MapDrawMode = MapDrawShape | MapDrawAction | null
interface MapDrawContextType {
    readonly featureGroup: L.FeatureGroup | null
    activeMode: MapDrawMode
    setActiveMode: (mode: MapDrawMode) => void
    readonly editControlRef: React.RefObject<EditToolbar.Edit | null>
    readonly deleteControlRef: React.RefObject<EditToolbar.Delete | null>
}

const MapDrawContext = createContext<MapDrawContextType | null>(null)

function useMapDrawContext() {
    return useContext(MapDrawContext)
}

function MapDrawControl({
    className,
    onLayersChange,
    ...props
}: React.ComponentProps<"div"> & {
    onLayersChange?: (layers: L.FeatureGroup) => void
}) {
    const { L, LeafletDraw } = useLeaflet()
    const map = useMap()
    const featureGroupRef = useRef<L.FeatureGroup | null>(null)
    const editControlRef = useRef<EditToolbar.Edit | null>(null)
    const deleteControlRef = useRef<EditToolbar.Delete | null>(null)
    const [activeMode, setActiveMode] = useState<MapDrawMode>(null)

    useEffect(() => {
        if (!L || !LeafletDraw) return

        // moved event handler definition into useEffect (from immediately above) 
        // to avoid needing to wrap each event handler in useCallback()
        function handleDrawCreated(event: DrawEvents.Created) {
            if (!featureGroupRef.current) return
            const { layer } = event
            featureGroupRef.current.addLayer(layer)
            onLayersChange?.(featureGroupRef.current)
            setActiveMode(null)
        }

        function handleDrawEditedOrDeleted() {
            if (!featureGroupRef.current) return
            onLayersChange?.(featureGroupRef.current)
            setActiveMode(null)
        }

        map.on(
            L.Draw.Event.CREATED,
            handleDrawCreated as L.LeafletEventHandlerFn
        )
        map.on(L.Draw.Event.EDITED, handleDrawEditedOrDeleted)
        map.on(L.Draw.Event.DELETED, handleDrawEditedOrDeleted)

        return () => {
            map.off(
                L.Draw.Event.CREATED,
                handleDrawCreated as L.LeafletEventHandlerFn
            )
            map.off(L.Draw.Event.EDITED, handleDrawEditedOrDeleted)
            map.off(L.Draw.Event.DELETED, handleDrawEditedOrDeleted)
        }
    }, [L, LeafletDraw, map, onLayersChange])

    return (
        <MapDrawContext.Provider
            // prevent eslint react-hooks bug
            // allegedly assigning 'value' is considered accessing a ref during render
            // eslint-disable-next-line 
            value={{
                // prevent eslint react-hooks bug
                // allegedly featureGroupRef.current is accessing a ref during render
                // eslint-disable-next-line
                featureGroup: featureGroupRef.current,
                activeMode,
                setActiveMode,
                editControlRef,
                deleteControlRef,
            }}>
            <LeafletFeatureGroup ref={featureGroupRef} />
            <MapControlContainer className={cn("bottom-1 left-1", className)}>
                <ButtonGroup orientation="vertical" {...props} />
            </MapControlContainer>
        </MapDrawContext.Provider>
    )
}

function MapDrawShapeButton<T extends Draw.Feature>({
    drawMode,
    createDrawTool,
    className,
    ...props
}: React.ComponentProps<"button"> & {
    drawMode: MapDrawShape
    createDrawTool: (L: typeof import("leaflet"), map: DrawMap) => T
}) {
    const drawContext = useMapDrawContext()
    if (!drawContext) {
        throw new Error("MapDrawShapeButton must be used within MapDrawControl")
    }
    const { L } = useLeaflet()
    const map = useMap()
    const controlRef = useRef<T | null>(null)
    const { activeMode, setActiveMode } = drawContext
    const isActive = activeMode === drawMode

    useEffect(() => {
        if (!L || !isActive) {
            controlRef.current?.disable()
            controlRef.current = null
            return
        }
        const control = createDrawTool(L, map as DrawMap)
        control.enable()
        controlRef.current = control
        return () => {
            control.disable()
            controlRef.current = null
        }
    }, [L, map, isActive, createDrawTool])

    function handleClick() {
        setActiveMode(isActive ? null : drawMode)
    }

    return (
        <Button
            type="button"
            size="icon-sm"
            aria-label={`Draw ${drawMode}`}
            title={`Draw ${drawMode}`}
            className={cn("border", className)}
            variant={isActive ? "default" : "secondary"}
            disabled={activeMode === "edit" || activeMode === "delete"}
            onClick={handleClick}
            {...props}
        />
    )
}

function MapDrawMarker({ ...props }: DrawOptions.MarkerOptions) {
    return (
        <MapDrawShapeButton
            drawMode="marker"
            createDrawTool={(L, map) =>
                new L.Draw.Marker(map, {
                    icon: L.divIcon({
                        className: "", // For fixing the moving bug when going in and out the edit mode
                        iconAnchor: [12, 12],
                        html: renderToString(<MapPinIcon className="size-6" />),
                    }),
                    ...props,
                })
            }>
            <MapPinIcon />
        </MapDrawShapeButton>
    )
}

function MapDrawPolyline({
    showLength = false,
    drawError = {
        color: "var(--color-destructive)",
    },
    shapeOptions = {
        color: "var(--color-primary)",
        opacity: 1,
        weight: 2,
    },
    ...props
}: DrawOptions.PolylineOptions) {
    const mapDrawHandleIcon = useMapDrawHandleIcon()

    return (
        <MapDrawShapeButton
            drawMode="polyline"
            createDrawTool={(L, map) =>
                new L.Draw.Polyline(map, {
                    ...(mapDrawHandleIcon
                        ? {
                              icon: mapDrawHandleIcon,
                              touchIcon: mapDrawHandleIcon,
                          }
                        : {}),
                    showLength,
                    drawError,
                    shapeOptions,
                    ...props,
                })
            }>
            <WaypointsIcon />
        </MapDrawShapeButton>
    )
}

function MapDrawCircle({
    showRadius = false,
    shapeOptions = {
        color: "var(--color-primary)",
        opacity: 1,
        weight: 2,
    },
    ...props
}: DrawOptions.CircleOptions) {
    return (
        <MapDrawShapeButton
            drawMode="circle"
            createDrawTool={(L, map) =>
                new L.Draw.Circle(map, {
                    showRadius,
                    shapeOptions,
                    ...props,
                })
            }>
            <CircleIcon />
        </MapDrawShapeButton>
    )
}

function MapDrawRectangle({
    showArea = false,
    shapeOptions = {
        color: "var(--color-primary)",
        opacity: 1,
        weight: 2,
    },
    ...props
}: DrawOptions.RectangleOptions) {
    return (
        <MapDrawShapeButton
            drawMode="rectangle"
            createDrawTool={(L, map) =>
                new L.Draw.Rectangle(map, {
                    showArea,
                    shapeOptions,
                    ...props,
                })
            }>
            <SquareIcon />
        </MapDrawShapeButton>
    )
}

function MapDrawPolygon({
    drawError = {
        color: "var(--color-destructive)",
    },
    shapeOptions = {
        color: "var(--color-primary)",
        opacity: 1,
        weight: 2,
    },
    ...props
}: DrawOptions.PolygonOptions) {
    const mapDrawHandleIcon = useMapDrawHandleIcon()

    return (
        <MapDrawShapeButton
            drawMode="polygon"
            createDrawTool={(L, map) =>
                new L.Draw.Polygon(map, {
                    ...(mapDrawHandleIcon
                        ? {
                              icon: mapDrawHandleIcon,
                              touchIcon: mapDrawHandleIcon,
                          }
                        : {}),
                    drawError,
                    shapeOptions,
                    ...props,
                })
            }>
            <PentagonIcon />
        </MapDrawShapeButton>
    )
}

function MapDrawActionButton<T extends EditToolbar.Edit | EditToolbar.Delete>({
    drawAction,
    createDrawTool,
    controlRef,
    className,
    ...props
}: React.ComponentProps<"button"> & {
    drawAction: MapDrawAction
    createDrawTool: (
        L: typeof import("leaflet"),
        map: DrawMap,
        featureGroup: L.FeatureGroup
    ) => T
    controlRef: React.RefObject<T | null>
}) {
    const drawContext = useMapDrawContext()
    if (!drawContext)
        throw new Error(
            "MapDrawActionButton must be used within MapDrawControl"
        )

    const { L } = useLeaflet()
    const map = useMap()
    const { featureGroup, activeMode, setActiveMode } = drawContext
    const isActive = activeMode === drawAction
    const hasFeatures = featureGroup?.getLayers().length ?? 0 > 0

    useEffect(() => {
        if (!L || !featureGroup || !isActive) {
            controlRef.current?.disable?.()
            controlRef.current = null
            return
        }
        const control = createDrawTool(L, map as DrawMap, featureGroup)
        control.enable?.()
        controlRef.current = control
        return () => {
            control.disable?.()
            controlRef.current = null
        }
        // prevent eslint react-hooks bug
        // allegedly controlRef is a missing dependency
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [L, map, isActive, featureGroup, createDrawTool])

    function handleClick() {
        controlRef.current?.save()
        setActiveMode(isActive ? null : drawAction)
    }

    return (
        <Button
            type="button"
            size="icon-sm"
            aria-label={`${drawAction === "edit" ? "Edit" : "Remove"} shapes`}
            title={`${drawAction === "edit" ? "Edit" : "Remove"} shapes`}
            variant={isActive ? "default" : "secondary"}
            disabled={!hasFeatures}
            onClick={handleClick}
            className={cn("border", className)}
            {...props}
        />
    )
}

function MapDrawEdit({
    selectedPathOptions = {
        color: "var(--color-primary)",
        fillColor: "var(--color-primary)",
        weight: 2,
    },
    ...props
}: Omit<EditToolbar.EditHandlerOptions, "featureGroup">) {
    const { L } = useLeaflet()
    const mapDrawHandleIcon = useMapDrawHandleIcon()
    const drawContext = useMapDrawContext()
    if (!drawContext) {
        throw new Error("MapDrawEdit must be used within MapDrawControl")
    }

    useEffect(() => {
        if (!L || !mapDrawHandleIcon) return

        L.Edit.PolyVerticesEdit.mergeOptions({
            icon: mapDrawHandleIcon,
            touchIcon: mapDrawHandleIcon,
            drawError: {
                color: "var(--color-destructive)",
            },
        })
        L.Edit.SimpleShape.mergeOptions({
            moveIcon: mapDrawHandleIcon,
            resizeIcon: mapDrawHandleIcon,
            touchMoveIcon: mapDrawHandleIcon,
            touchResizeIcon: mapDrawHandleIcon,
        })
        // prevent eslint react-hooks bug
        // L is a constant but that doesn't mean we can't alter its properties
        // eslint-disable-next-line react-hooks/immutability
        L.drawLocal.edit.handlers.edit.tooltip = {
            text: "Drag handles or markers to edit.",
            subtext: "",
        }
        L.drawLocal.edit.handlers.remove.tooltip = {
            text: "Click on a shape to remove.",
        }        
        // prevent eslint react-hooks bug
        // allegedly L is a missing dependency
        // eslint-disable-next-line react-hooks/exhaustive-deps        
    }, [mapDrawHandleIcon])

    return (
        <MapDrawActionButton
            drawAction="edit"
            controlRef={drawContext.editControlRef}
            createDrawTool={(L, map, featureGroup) =>
                new L.EditToolbar.Edit(map, {
                    featureGroup,
                    selectedPathOptions,
                    ...props,
                })
            }>
            <PenLineIcon />
        </MapDrawActionButton>
    )
}

function MapDrawDelete() {
    const drawContext = useMapDrawContext()
    if (!drawContext) {
        throw new Error("MapDrawDelete must be used within MapDrawControl")
    }

    return (
        <MapDrawActionButton
            drawAction="delete"
            controlRef={drawContext.deleteControlRef}
            createDrawTool={(L, map, featureGroup) =>
                new L.EditToolbar.Delete(map, { featureGroup })
            }>
            <Trash2Icon />
        </MapDrawActionButton>
    )
}

function MapDrawUndo({ className, ...props }: React.ComponentProps<"button">) {
    const drawContext = useMapDrawContext()
    if (!drawContext)
        throw new Error("MapDrawUndo must be used within MapDrawControl")

    const { activeMode, setActiveMode, editControlRef, deleteControlRef } =
        drawContext

    const isInEditMode = activeMode === "edit"
    const isInDeleteMode = activeMode === "delete"
    const isActive = isInEditMode || isInDeleteMode

    function handleUndo() {
        if (isInEditMode) {
            editControlRef.current?.revertLayers()
        } else if (isInDeleteMode) {
            deleteControlRef.current?.revertLayers()
        }
        setActiveMode(null)
    }

    return (
        <Button
            type="button"
            size="icon-sm"
            variant="secondary"
            aria-label={`Undo ${activeMode}`}
            title={`Undo ${activeMode}`}
            onClick={handleUndo}
            disabled={!isActive}
            className={cn("border", className)}
            {...props}>
            <Undo2Icon />
        </Button>
    )
}

function MapControlContainer({
    className,
    ...props
}: React.ComponentPropsWithoutRef<"div">) {
    const { L } = useLeaflet()
    const containerRef = useRef<HTMLDivElement>(null)

    useEffect(() => {
        if (!L) return
        const element = containerRef.current
        if (!element) return
        L.DomEvent.disableClickPropagation(element)
        L.DomEvent.disableScrollPropagation(element)
    }, [L])

    return (
        <div
            ref={containerRef}
            className={cn("absolute z-1000 size-fit cursor-default", className)}
            {...props}
        />
    )
}

function useMapDrawHandleIcon() {
    const { L } = useLeaflet()
    if (!L) return null

    return L.divIcon({
        iconAnchor: [8, 8],
        html: renderToString(
            <CircleIcon className="fill-primary stroke-primary size-4 transition-transform hover:scale-110" />
        ),
    })
}

// For React compatibility!
// We also have to replace the stock version of useLeaflet()
// BTW, the main difference seems to be that the React version uses import() instead of require().
// Additionally, import() employs callbacks to invoke setL() and setLeafDraw().
// I'm just going to make the change below and comment out the old lines instead of duplicating the entire function

// 2026-09-29: exporting anything except components from a tsx file violates eslint-plugin-react-refresh
// useLeaflet() is a hook, so it needs to be moved to a ts file
// function useLeaflet() {
//     const [L, setL] = useState<typeof import("leaflet") | null>(null)
//     const [LeafletDraw, setLeafletDraw] = useState<
//         typeof import("leaflet-draw") | null
//     >(null)

//     useEffect(() => {
//         if (L && LeafletDraw) return
//         if (typeof window !== "undefined") {
//             if (!L) {
//                 // default, nextJS version
//                 // setL(require("leaflet"))
//                 // React version
//                 import("leaflet").then((module) => {
//                     setL(module)
//                 })
//             }
//             if (!LeafletDraw) {
//                 // default, nextJS version
//                 // setLeafletDraw(require("leaflet-draw"))
//                 // React version
//                 import("leaflet-draw").then((module) => {
//                     setLeafletDraw(module)
//                 })
//             }
//         }
//     }, [L, LeafletDraw])

//     return { L, LeafletDraw }
// }


function useDebounceLoadingState(delay = 200) {
    const [isLoading, setIsLoading] = useState(false)
    const [showLoading, setShowLoading] = useState(false)
    const timeoutRef = useRef<NodeJS.Timeout | null>(null)

    useEffect(() => {
        if (isLoading) {
            timeoutRef.current = setTimeout(() => {
                setShowLoading(true)
            }, delay)
        } else {
            if (timeoutRef.current) {
                clearTimeout(timeoutRef.current)
                timeoutRef.current = null
            }
            // prevent eslint react-hooks bug
            // I'm not convinced that setShowLoading(false) is a problem
            // eslint-disable-next-line react-hooks/set-state-in-effect
            setShowLoading(false)
        }

        return () => {
            if (timeoutRef.current) {
                clearTimeout(timeoutRef.current)
            }
        }
    }, [isLoading, delay])

    return [showLoading, setIsLoading] as const
}

/**
 * We need to add our own wrapper for WMSTileLayer.
 */
function MapWMSTileLayer({
    name = "Default",
    url,
    layers,
    format = 'image/png',
    transparent = true,
    version,
    attribution,
    darkUrl,
    darkAttribution,
    ...props
}: Partial<WMSTileLayerProps> & {
    name?: string
    darkUrl?: string
    darkAttribution?: string
    ref?: Ref<TileLayer.WMS>
}) {
    const map = useMap()
    if (map.attributionControl) {
        map.attributionControl.setPrefix("")
    }

    const context = useContext(MapLayersContext)
    const DEFAULT_URL =
        "https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}.png"
    const DEFAULT_DARK_URL =
        "https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}.png"

    const { resolvedTheme } = useTheme()
    const resolvedUrl =
        resolvedTheme === "dark"
            ? (darkUrl ?? url ?? DEFAULT_DARK_URL)
            : (url ?? DEFAULT_URL)
    const resolvedAttribution =
        resolvedTheme === "dark" && darkAttribution
            ? darkAttribution
            : (attribution ??
              '&copy; <a href="http://www.openstreetmap.org/copyright">OpenStreetMap</a>, &copy; <a href="https://carto.com/attributions">CARTO</a>')

    useEffect(() => {
        if (context) {
            context.registerTileLayer({
                name,
                url: resolvedUrl,
                attribution: resolvedAttribution,
            })
        }
        // prevent bug with eslint react-hooks
        // alleged missing dependencies are resolvedUrl and resolvedAttribution
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [context, name, url, attribution])

    if (context && context.selectedTileLayer !== name) {
        return null
    }

    return (
        <LeafletWMSTileLayer
            url={resolvedUrl}
            attribution={resolvedAttribution}
            layers={layers}
            transparent={transparent}
            format={format}
            version={version}
            {...props}
        />
    )
}

export {
    Map,
    MapCircle,
    MapCircleMarker,
    MapControlContainer,
    MapDrawCircle,
    MapDrawControl,
    MapDrawDelete,
    MapDrawEdit,
    MapDrawMarker,
    MapDrawPolygon,
    MapDrawPolyline,
    MapDrawRectangle,
    MapDrawUndo,
    MapFeatureGroup,
    MapLayerGroup,
    MapLayers,
    MapLayersControl,
    MapLocateControl,
    MapMarker,
    MapMarkerClusterGroup,
    MapPolygon,
    MapPolyline,
    MapPopup,
    MapRectangle,
    MapSearchControl,
    MapTileLayer,
    MapTooltip,
    MapZoomControl,
    // to comply with only export components
    // useLeaflet,
    MapWMSTileLayer,
}
