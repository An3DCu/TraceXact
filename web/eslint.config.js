// ESLint reads the types through typescript-eslint. CI fails on any finding.
import js from "@eslint/js";
import reactHooks from "eslint-plugin-react-hooks";
import { defineConfig, globalIgnores } from "eslint/config";
import tseslint from "typescript-eslint";

export default defineConfig(
  globalIgnores(["dist", "test-results"]),
  {
    files: ["**/*.{ts,tsx,js}"],
    extends: [
      js.configs.recommended,
      tseslint.configs.strictTypeChecked,
      tseslint.configs.stylisticTypeChecked,
      reactHooks.configs.flat.recommended,
    ],
    languageOptions: {
      parserOptions: {
        // tsconfig.json covers the app and its tests. The files named here run in Node.
        projectService: {
          allowDefaultProject: [
            "vite.config.ts",
            "playwright.config.ts",
            "e2e/*.ts",
          ],
          defaultProject: "tsconfig.node.json",
        },
        tsconfigRootDir: import.meta.dirname,
      },
    },
  },
  {
    // This file is JavaScript. No tsconfig covers it.
    files: ["**/*.js"],
    extends: [tseslint.configs.disableTypeChecked],
  },
);
