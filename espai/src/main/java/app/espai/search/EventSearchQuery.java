package app.espai.search;

import java.time.LocalDateTime;

/**
 *
 * @author rborowski
 */
public class EventSearchQuery extends SearchQuery {
  
  private Long season;
  private LocalDateTime minDateTime;
  private LocalDateTime maxDateTime;
  private Long serial;
  private Long productionType;
  private Boolean hidden;
  private Boolean reservable;
  private String status;
  private Boolean childEvents;

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the season
   */
  public Long getSeason() {
    return season;
  }
  
  /**
   * @param season the season to set
   */
  public void setSeason(Long season) {
    this.season = season;
  }
  
  /**
   * @return the minDateTime
   */
  public LocalDateTime getMinDateTime() {
    return minDateTime;
  }
  
  /**
   * @param minDateTime the minDateTime to set
   */
  public void setMinDateTime(LocalDateTime minDateTime) {
    this.minDateTime = minDateTime;
  }
  
  /**
   * @return the maxDateTime
   */
  public LocalDateTime getMaxDateTime() {
    return maxDateTime;
  }
  
  /**
   * @param maxDateTime the maxDateTime to set
   */
  public void setMaxDateTime(LocalDateTime maxDateTime) {
    this.maxDateTime = maxDateTime;
  }

  /**
   * @return the serial
   */
  public Long getSerial() {
    return serial;
  }

  /**
   * @param serial the serial to set
   */
  public void setSerial(Long serial) {
    this.serial = serial;
  }

  /**
   * @return the productionType
   */
  public Long getProductionType() {
    return productionType;
  }

  /**
   * @param productionType the productionType to set
   */
  public void setProductionType(Long productionType) {
    this.productionType = productionType;
  }

  /**
   * @return the hidden
   */
  public Boolean getHidden() {
    return hidden;
  }

  /**
   * @param hidden the hidden to set
   */
  public void setHidden(Boolean hidden) {
    this.hidden = hidden;
  }

  /**
   * @return the reservable
   */
  public Boolean getReservable() {
    return reservable;
  }

  /**
   * @param reservable the reservable to set
   */
  public void setReservable(Boolean reservable) {
    this.reservable = reservable;
  }
  
  /**
   * @return the status
   */
  public String getStatus() {
    return status;
  }
  
  /**
   * @param status the status to set
   */
  public void setStatus(String status) {
    this.status = status;
  }

  /**
   * @return the childEvents
   */
  public Boolean hasChildEvents() {
    return childEvents;
  }

  /**
   * @param childEvents the childEvents to set
   */
  public void setChildEvents(Boolean childEvents) {
    this.childEvents = childEvents;
  }
  //</editor-fold>

}