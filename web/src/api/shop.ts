import { useQuery } from "@tanstack/react-query";
import { NoAnswer, toApiError } from "./problem";

// The shapes come from docs/openapi.yaml. The open routes need no token.

export type Material = "wood" | "glass" | "metal";

export interface CatalogItem {
  id: string;
  name: string;
  material: Material;
  price_cents: number;
  description: string;
}

export interface PortfolioPiece {
  id: string;
  title: string;
  description: string;
  position: number;
}

export interface StaffMember {
  id: string;
  name: string;
  job: string;
  about: string;
  position: number;
}

async function read<T>(path: string): Promise<T> {
  let response: Response;

  try {
    response = await fetch(path);
  } catch (error) {
    throw new NoAnswer("No answer came back.", { cause: error });
  }

  if (!response.ok) {
    throw await toApiError(response);
  }

  return (await response.json()) as T;
}

async function items<T>(path: string): Promise<T[]> {
  return (await read<{ items: T[] }>(path)).items;
}

// Every key starts with "shop". A sign-in or a sign-out keeps only these.
export function useCatalog(
  options: { enabled?: boolean; fresh?: boolean } = {},
) {
  return useQuery({
    queryKey: ["shop", "catalog"],
    queryFn: () => items<CatalogItem>("/api/catalog"),
    enabled: options.enabled ?? true,
    // The cart page asks again each time it opens. Its prices are today's.
    refetchOnMount: options.fresh === true ? "always" : true,
  });
}

export function usePortfolio() {
  return useQuery({
    queryKey: ["shop", "portfolio"],
    queryFn: () => items<PortfolioPiece>("/api/portfolio"),
  });
}

export function useTeam() {
  return useQuery({
    queryKey: ["shop", "team"],
    queryFn: () => items<StaffMember>("/api/team"),
  });
}

export function useAbout() {
  return useQuery({
    queryKey: ["shop", "about"],
    queryFn: async () => (await read<{ text: string }>("/api/about")).text,
  });
}
