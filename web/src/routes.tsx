import type { RouteObject } from "react-router";
import { Frame } from "./components/Frame";
import { AboutPage } from "./pages/about/AboutPage";
import { AccountPage } from "./pages/account/AccountPage";
import { CartPage } from "./pages/cart/CartPage";
import { CatalogPage } from "./pages/catalog/CatalogPage";
import { CheckoutPage } from "./pages/checkout/CheckoutPage";
import { HomePage } from "./pages/home/HomePage";
import { ItemPage } from "./pages/item/ItemPage";
import { NotFoundPage } from "./pages/not-found/NotFoundPage";
import { PageError } from "./pages/page-error/PageError";
import { OrderPage } from "./pages/orders/OrderPage";
import { OrdersPage } from "./pages/orders/OrdersPage";
import { ForgotPasswordPage } from "./pages/password/ForgotPasswordPage";
import { ResetPasswordPage } from "./pages/password/ResetPasswordPage";
import { PayPage } from "./pages/pay/PayPage";
import { PortfolioPage } from "./pages/portfolio/PortfolioPage";
import { RegisterPage } from "./pages/register/RegisterPage";
import { SignInPage } from "./pages/sign-in/SignInPage";
import { PeoplePage } from "./pages/staff/PeoplePage";
import { StaffOrderPage } from "./pages/staff/StaffOrderPage";
import { StaffOrdersPage } from "./pages/staff/StaffOrdersPage";
import { TeamPage } from "./pages/team/TeamPage";
import { ThanksPage } from "./pages/thanks/ThanksPage";

// Any address without a route shows the not-found text.
// A page that throws shows PageError inside the frame. A broken frame shows the line alone.
// The test payment page stands outside the frame.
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
          { path: "checkout", element: <CheckoutPage /> },
          { path: "thanks", element: <ThanksPage /> },
          { path: "orders", element: <OrdersPage /> },
          { path: "orders/:id", element: <OrderPage /> },
          { path: "staff/orders", element: <StaffOrdersPage /> },
          { path: "staff/orders/:id", element: <StaffOrderPage /> },
          { path: "staff/people", element: <PeoplePage /> },
          { path: "sign-in", element: <SignInPage /> },
          { path: "register", element: <RegisterPage /> },
          { path: "forgot-password", element: <ForgotPasswordPage /> },
          { path: "reset-password", element: <ResetPasswordPage /> },
          { path: "account", element: <AccountPage /> },
          { path: "*", element: <NotFoundPage /> },
        ],
      },
    ],
  },
  { path: "/pay/:id", element: <PayPage />, errorElement: <PageError /> },
];
