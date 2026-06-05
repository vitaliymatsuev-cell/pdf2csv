<?php
interface ParserInterface {
    public function parsePage($html, $article): array;
    public function getBrand(): string;
    public function getUrlPattern(): string; // ← Новый метод
}
?>