import { existsSync, readFileSync, rmSync } from 'fs';
import {
    e2eConfigCachePath,
    e2eEventsCachePath,
    e2eRoutesCachePath,
    e2eServerStatePath,
    e2eTemplateDatabasePath,
    e2eTwoFactorFixturesPath,
} from './server-environment';

type ServerState = {
    pid: number;
    url: string;
    realtimePids?: number[];
};

export default function globalTeardown(): void {
    rmSync(e2eTemplateDatabasePath, { force: true });
    rmSync(e2eTwoFactorFixturesPath, { force: true });
    rmSync(e2eConfigCachePath, { force: true });
    rmSync(e2eRoutesCachePath, { force: true });
    rmSync(e2eEventsCachePath, { force: true });

    if (!existsSync(e2eServerStatePath)) {
        return;
    }

    const state = JSON.parse(
        readFileSync(e2eServerStatePath, 'utf8'),
    ) as ServerState;

    try {
        for (const pid of [...(state.realtimePids ?? []), state.pid]) {
            try {
                process.kill(pid);
            } catch (error) {
                if ((error as NodeJS.ErrnoException).code !== 'ESRCH') {
                    throw error;
                }
            }
        }
    } catch (error) {
        const code = (error as NodeJS.ErrnoException).code;

        if (code !== 'ESRCH') {
            throw error;
        }
    } finally {
        rmSync(e2eServerStatePath, { force: true });
    }
}
