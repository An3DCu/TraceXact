import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { createBrowserRouter, RouterProvider } from "react-router";
import "./global.css";
import { routes } from "./routes";

const root = document.getElementById("root");

if (root === null) {
  throw new Error("index.html has no element with the id root.");
}

createRoot(root).render(
  <StrictMode>
    <RouterProvider router={createBrowserRouter(routes)} />
  </StrictMode>,
);
