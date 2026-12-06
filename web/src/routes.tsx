import type { RouteObject } from "react-router";
import { Frame } from "./components/Frame";
import { AccountPage } from "./pages/account/AccountPage";
import { HomePage } from "./pages/home/HomePage";
import { NotFoundPage } from "./pages/not-found/NotFoundPage";
import { PageError } from "./pages/page-error/PageError";
import { RegisterPage } from "./pages/register/RegisterPage";
import { SignInPage } from "./pages/sign-in/SignInPage";

// Each page gets its route in the PR that builds it. Any other address shows the not-found text.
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
          { path: "sign-in", element: <SignInPage /> },
          { path: "register", element: <RegisterPage /> },
          { path: "account", element: <AccountPage /> },
          { path: "*", element: <NotFoundPage /> },
        ],
      },
    ],
  },
];
