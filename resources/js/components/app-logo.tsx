import { SharedData } from '@/types';
// import AppLogoIcon from './app-logo-icon';
import HtmlImage from './html-image';
import { usePage } from '@inertiajs/react';
import logoImage from '@img/forest-products-locator_logo@2x.png';


export default function AppLogo() {
    // get application name from page properties
    const { name } = usePage<SharedData>().props;

    return (
        <>
            <div className="flex aspect-square size-20 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground">
                <HtmlImage 
                    src={logoImage}
                    // decorative: the site name is right beside it, so a text alternative would just repeat it
                    // in the home link's name ("Forest Products Locator logo Forest Products Locator")
                    alt=""
                    className="size-16 lg:size-18 fill-current text-velvet dark:text-velvet" />
            </div>
            <div className="ml-0.5 Xlg:ml-px xl:m-1 grid text-left text-xl  xl:text-2xl text-wrap lg:max-w-48.75">
                <span className="mb-0.5 text-wrap leading-tight font-bold font-serif pr-12 md:pr-0">
                    { name }
                </span>
            </div>
        </>
    );
}
