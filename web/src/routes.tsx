import type { RouteObject } from "react-router";
import { Frame } from "./components/Frame";
import { AboutPage } from "./pages/about/AboutPage";
import { AccountPage } from "./pages/account/AccountPage";
import { CartPage } from "./pages/cart/CartPage";
import { CatalogPage } from "./pages/catalog/CatalogPage";
import { HomePage } from "./pages/home/HomePage";
import { ItemPage } from "./pages/item/ItemPage";
import { NotFoundPage } from "./pages/not-found/NotFoundPage";
import { PageError } from "./pages/page-error/PageError";
import { PortfolioPage } from "./pages/portfolio/PortfolioPage";
import { RegisterPage } from "./pages/register/RegisterPage";
import { SignInPage } from "./pages/sign-in/SignInPage";
import { TeamPage } from "./pages/team/TeamPage";

// Any address without a route shows the not-found text.
// A page that throws shows PageError inside the frame. A broken frame shows the line alone.
export const routes: RouteObject[] = [
  {
    path: "/",
    element: <Frame />,
    errorElement: <PageError />,
    children: [
      {
        errorElement: <PageError />,
        children: [
          { index: true, element: <HomePage /> },
          { path: "catalog", element: <CatalogPage /> },
          { path: "catalog/:id", element: <ItemPage /> },
          { path: "portfolio", element: <PortfolioPage /> },
          { path: "team", element: <TeamPage /> },
          { path: "about", element: <AboutPage /> },
          { path: "cart", element: <CartPage /> },
          { path: "sign-in", element: <SignInPage /> },
          { path: "register", element: <RegisterPage /> },
          { path: "account", element: <AccountPage /> },
          { path: "*", element: <NotFoundPage /> },
        ],
      },
    ],
  },
];
