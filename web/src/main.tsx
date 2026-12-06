import { QueryClientProvider } from "@tanstack/react-query";
import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { createBrowserRouter, RouterProvider } from "react-router";
import { queryClient } from "./api/queryClient";
import { startSession } from "./api/session";
import "./global.css";
import { routes } from "./routes";

const root = document.getElementById("root");

if (root === null) {
  throw new Error("index.html has no element with the id root.");
}

// The first refresh starts before React renders. StrictMode's second effect run can't repeat it.
void startSession();

createRoot(root).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={createBrowserRouter(routes)} />
    </QueryClientProvider>
  </StrictMode>,
);
