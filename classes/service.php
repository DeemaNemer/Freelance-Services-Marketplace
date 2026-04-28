<?php
class Service {
    private string $service_id;
    private string $freelancer_id;
    private string $title;
    private string $category;
    private string $subcategory;
    private string $description;
    private float $price;
    private int $delivery_time;
    private int $revisions_included;
    private ?string $image_1;
    private ?string $image_2;
    private ?string $image_3;
    private string $added_at;
    private ?string $freelancer_name = null;

    public function __construct(
        string $service_id,
        string $freelancer_id,
        string $title,
        string $category,
        string $subcategory,
        string $description,
        float $price,
        int $delivery_time,
        int $revisions_included,
        ?string $image_1,
        ?string $image_2,
        ?string $image_3,
        string $added_at
    ) {
        $this->service_id = $service_id;
        $this->freelancer_id = $freelancer_id;
        $this->title = $title;
        $this->category = $category;
        $this->subcategory = $subcategory;
        $this->description = $description;
        $this->price = (float)$price;
        $this->delivery_time = (int)$delivery_time;
        $this->revisions_included = (int)$revisions_included;
        $this->image_1 = $image_1;
        $this->image_2 = $image_2;
        $this->image_3 = $image_3;
        $this->added_at = $added_at;
    }

    public function getServiceId(): string { return $this->service_id; }
    public function getFreelancerId(): string { return $this->freelancer_id; }
    public function getTitle(): string { return $this->title; }
    public function getCategory(): string { return $this->category; }
    public function getSubcategory(): string { return $this->subcategory; }
    public function getDescription(): string { return $this->description; }
    public function getPrice(): float { return $this->price; }
    public function getDeliveryTime(): int { return $this->delivery_time; }
    public function getRevisionsIncluded(): int { return $this->revisions_included; }
    public function getImage(): ?string { return $this->image_1; }
    public function getImage2(): ?string { return $this->image_2; }
    public function getImage3(): ?string { return $this->image_3; }
    public function getAddedAt(): string { return $this->added_at; }

    public function setFreelancerName(?string $name): void { $this->freelancer_name = $name; }
    public function getFreelancerName(): string { return $this->freelancer_name ?? 'Freelancer'; }

    public function getFormattedPrice(): string {
        return '$' . number_format($this->price, 2);
    }
    public function calculateServiceFee(): float {
        return round($this->price * 0.05, 2);
    }
    public function getTotalWithFee(): float {
        return round($this->price + $this->calculateServiceFee(), 2);
    }
    public function getFormattedServiceFee(): string {
        return '$' . number_format($this->calculateServiceFee(), 2);
    }
    public function getFormattedTotal(): string {
        return '$' . number_format($this->getTotalWithFee(), 2);
    }
    public function getFormattedDelivery(): string {
        return $this->delivery_time . ' days';
    }
    public function getFormattedRevisions(): string {
        return $this->revisions_included === 999 ? 'Unlimited' : (string)$this->revisions_included;
    }
}
