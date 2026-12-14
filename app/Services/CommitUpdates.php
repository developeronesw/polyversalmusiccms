<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class CommitUpdates
{
    private const API = 'https://api.github.com/repos/developeronesw/polyversalmusiccms/';

    public static function installed(): ?string
    {
        $found = [];
        foreach (['BUILD_COMMIT', '.pv-release'] as $name) {
            $path = base_path($name);
            if (!is_file($path)) continue;
            if (is_link($path) || !is_readable($path)) return null;
            $sha = trim((string)file_get_contents($path, false, null, 0, 128));
            if (!preg_match('/^[a-f0-9]{40}$/D', $sha)) return null;
            $found[$sha] = true;
        }
        return count($found) === 1 ? array_key_first($found) : null;
    }

    private static function get(string $path): array
    {
        $response = Http::acceptJson()->withUserAgent('PolyversalMusicCMS')
            ->withoutRedirecting()->connectTimeout(2)->timeout(5)->get(self::API.$path);
        if (!$response->successful() || !is_array($response->json())) {
            throw new RuntimeException('GitHub comparison unavailable.');
        }
        return $response->json();
    }

    public static function compare(?string $tag): array
    {
        $installed = self::installed();
        if (!$installed) return ['state'=>'unknown'];
        $diff = self::get('compare/'.$installed.'...main');
        $status = $diff['status'] ?? '';
        if (!in_array($status, ['identical','ahead','behind','diverged'], true)) return ['state'=>'unknown'];
        if ($status !== 'ahead') return ['state'=>$status];
        $commits = [];
        foreach (array_reverse($diff['commits'] ?? []) as $entry) {
            $sha = $entry['sha'] ?? '';
            if (!is_string($sha) || !preg_match('/^[a-f0-9]{40}$/D',$sha)) continue;
            $commits[] = ['sha'=>$sha,'title'=>mb_substr(explode("\n",$entry['commit']['message'] ?? '')[0],0,140)];
            if (count($commits) === 15) break;
        }
        if (!$commits) return ['state'=>'unknown'];
        $result = ['state'=>'ahead','count'=>(int)($diff['ahead_by']??count($commits)),'commits'=>$commits];
        if (!$tag || !preg_match('/^v?\d+\.\d+\.\d+$/D',$tag)) return $result;
        try {
            // Resolve the tag itself. target_commitish can be a moving branch name.
            $sha = self::get('commits/'.$tag)['sha'] ?? null;
            if (!in_array($sha,array_column($commits,'sha'),true)) return $result;
            $runs = self::get('actions/runs?branch=main&event=push&head_sha='.$sha.'&per_page=50');
            foreach ($runs['workflow_runs'] ?? [] as $run) {
                if (($run['name']??'') !== 'Polyversal full regression QA' || ($run['head_sha']??'') !== $sha
                    || ($run['head_branch']??'') !== 'main' || ($run['event']??'') !== 'push') continue;
                if (($run['status']??'')==='completed' && ($run['conclusion']??'')==='success') {
                    $result['eligible']=$sha;
                    $result['tag']=$tag;
                }
                break;
            }
        } catch (\Throwable $e) {
            $result['verificationUnavailable']=true;
        }
        return $result;
    }
}
