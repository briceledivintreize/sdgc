import { execFileSync } from 'node:child_process';
import { e2eEnv } from '../../playwright.config';

/** Repart d'une base e2e vide et migrée (rôles et permissions système compris). */
export default function globalSetup(): void {
    execFileSync('php', ['artisan', 'migrate:fresh', '--force'], {
        env: { ...process.env, ...e2eEnv },
        stdio: 'inherit',
    });
}
